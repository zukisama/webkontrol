import 'dotenv/config';
import makeWASocket, {
  Browsers,
  DisconnectReason,
  downloadContentFromMessage,
  downloadMediaMessage,
  fetchLatestBaileysVersion,
  fetchLatestWaWebVersion,
  getContentType,
  useMultiFileAuthState
} from 'baileys';
import axios from 'axios';
import { spawn } from 'child_process';
import express from 'express';
import fs from 'fs';
import path from 'path';
import Pino from 'pino';
import QRCode from 'qrcode';
import qrcode from 'qrcode-terminal';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..', '..');
const authDir = path.resolve(__dirname, '..', 'auth');
const incomingMediaDir = path.resolve(__dirname, '..', 'storage', 'incoming');
const groupCachePath = path.resolve(__dirname, '..', 'storage', 'groups-cache.json');
const baileysLogPath = path.resolve(rootDir, 'storage', 'baileys.log');
const configPath = path.resolve(__dirname, '..', process.env.CONFIG_PATH || '../config.json');
const laravelWebhookUrl = process.env.LARAVEL_WEBHOOK_URL || 'http://127.0.0.1:8080/api/wa/incoming';
const bridgeSecret = process.env.WA_BRIDGE_SECRET || 'angin-surga-local-secret';
const port = Number(process.env.PORT || 8182);
const groupingWaitMs = 5000;

fs.mkdirSync(incomingMediaDir, { recursive: true });
fs.mkdirSync(path.dirname(baileysLogPath), { recursive: true });

const logger = Pino({ level: process.env.LOG_LEVEL || 'info' }, Pino.destination({ dest: baileysLogPath, sync: true }));

let sock = null;
let currentQr = null;
let connectionStatus = 'starting';
let connectedUser = null;
let reconnectTimer = null;
let offlineDrainTimer = null;
let restartingSocket = false;
const pendingDrafts = new Map();
const groupNameCache = new Map();
let groupListCache = { expiresAt: 0, groups: [] };

const origLog = console.log.bind(console);
const origErr = console.error.bind(console);
function writeBaileysLog(level, args) {
  try {
    const line = `[${new Date().toISOString()}] [${level}] ${args.map(a => typeof a === 'string' ? a : JSON.stringify(a)).join(' ')}\n`;
    fs.appendFileSync(baileysLogPath, line);
  } catch {}
}
console.log = (...args) => { origLog(...args); writeBaileysLog('INFO', args); };
console.error = (...args) => { origErr(...args); writeBaileysLog('ERROR', args); };

function loadPersistedGroups() {
  try {
    const raw = fs.readFileSync(groupCachePath, 'utf8');
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed.groups) ? parsed.groups : [];
  } catch {
    return [];
  }
}

function persistGroups(groups) {
  try {
    const unique = new Map();
    for (const group of [...loadPersistedGroups(), ...groups]) {
      if (group?.jid && group?.name) unique.set(group.jid, group);
    }
    fs.writeFileSync(groupCachePath, JSON.stringify({
      updatedAt: new Date().toISOString(),
      groups: Array.from(unique.values()).sort((a, b) => a.name.localeCompare(b.name, 'id'))
    }, null, 2));
  } catch (error) {
    console.error(`[WA] Gagal simpan cache grup: ${error.message}`);
  }
}

function connectedNumber() {
  const id = connectedUser?.id || connectedUser?.lid || '';
  const raw = String(id).split('@')[0].split(':')[0].replace(/\D/g, '');
  return raw || null;
}

function readConfig() {
  try {
    const raw = fs.readFileSync(configPath, 'utf8');
    return JSON.parse(raw);
  } catch (error) {
    console.error('[CONFIG] Gagal membaca config:', error.message);
    return { botActive: true, monitoredGroups: [], websites: [] };
  }
}

function normalizeText(value) {
  return String(value || '').trim().toLowerCase();
}

function groupNameMatches(groupName, targetName) {
  const current = normalizeText(groupName);
  const target = normalizeText(targetName);
  return Boolean(target && current && (current === target || current.includes(target) || target.includes(current)));
}

function isGroupJid(jid) {
  return typeof jid === 'string' && jid.endsWith('@g.us');
}

function getSenderKey(message) {
  // Pesan yang dikirim oleh nomor WA yang sedang login tetap diproses dan digabung dalam 1 draft.
  if (message.key.fromMe) return 'self-admin';
  return message.key.participant || message.key.remoteJid || 'unknown';
}

function unwrapContent(content) {
  let current = content;

  for (let i = 0; i < 8 && current; i++) {
    if (current.deviceSentMessage?.message) current = current.deviceSentMessage.message;
    else if (current.ephemeralMessage?.message) current = current.ephemeralMessage.message;
    else if (current.viewOnceMessage?.message) current = current.viewOnceMessage.message;
    else if (current.viewOnceMessageV2?.message) current = current.viewOnceMessageV2.message;
    else if (current.viewOnceMessageV2Extension?.message) current = current.viewOnceMessageV2Extension.message;
    else if (current.documentWithCaptionMessage?.message) current = current.documentWithCaptionMessage.message;
    else if (current.editedMessage?.message) current = current.editedMessage.message;
    else if (current.associatedChildMessage?.message) current = current.associatedChildMessage.message;
    else break;
  }

  return current || {};
}

function getText(message) {
  const content = unwrapContent(message.message);
  const type = getContentType(content);

  if (!type) return '';
  if (type === 'conversation') return content.conversation || '';
  if (type === 'extendedTextMessage') return content.extendedTextMessage?.text || '';
  if (type === 'imageMessage') return content.imageMessage?.caption || '';
  if (type === 'videoMessage') return content.videoMessage?.caption || '';
  if (type === 'documentMessage') return content.documentMessage?.caption || '';

  return '';
}

function mediaContent(message) {
  const content = unwrapContent(message.message);

  if (content.imageMessage) return { node: content.imageMessage, kind: 'image', type: 'imageMessage' };
  if (content.videoMessage) return { node: content.videoMessage, kind: 'video', type: 'videoMessage' };
  if (content.documentMessage) return { node: content.documentMessage, kind: 'document', type: 'documentMessage' };

  return null;
}

function extensionFromMime(mimetype) {
  const mime = String(mimetype || '').split(';')[0].toLowerCase();
  const map = {
    'image/jpeg': 'jpg',
    'image/jpg': 'jpg',
    'image/png': 'png',
    'image/webp': 'webp',
    'image/gif': 'gif',
    'video/mp4': 'mp4',
    'application/pdf': 'pdf'
  };
  return map[mime] || (mime.split('/')[1] || 'bin').replace(/[^a-z0-9]/g, '') || 'bin';
}

function safeFilename(name, mimetype, index) {
  const ext = extensionFromMime(mimetype);
  let filename = name || `wa_attachment_${index}_${Date.now()}.${ext}`;
  filename = filename.replace(/[\\/:*?"<>|]/g, '_');
  if (!/\.[a-z0-9]{2,6}$/i.test(filename)) filename += `.${ext}`;
  return filename;
}

function uniqueMediaPath(filename) {
  const stamp = `${Date.now()}_${Math.random().toString(16).slice(2)}`;
  return path.join(incomingMediaDir, `${stamp}_${filename}`);
}

async function bufferFromStream(stream) {
  const chunks = [];
  for await (const chunk of stream) chunks.push(chunk);
  return Buffer.concat(chunks);
}

async function downloadMedia(message, index) {
  const info = mediaContent(message);
  if (!info) return null;

  let buffer = null;
  let lastError = null;

  for (let attempt = 1; attempt <= 5; attempt++) {
    try {
      buffer = await downloadMediaMessage(
        message,
        'buffer',
        {},
        { logger, reuploadRequest: sock?.updateMediaMessage }
      );
    } catch (error) {
      lastError = error;
    }

    if (!buffer || buffer.length < 100) {
      try {
        const stream = await downloadContentFromMessage(info.node, info.kind);
        buffer = await bufferFromStream(stream);
      } catch (error) {
        lastError = error;
      }
    }

    if (buffer && buffer.length > 100) {
      const mimetype = info.node.mimetype || 'image/jpeg';
      const filename = safeFilename(info.node.fileName, mimetype, index);
      const filePath = uniqueMediaPath(filename);
      fs.writeFileSync(filePath, buffer);

      return {
        path: filePath,
        size: buffer.length,
        mimetype,
        filename,
        caption: info.node.caption || getText(message) || ''
      };
    }

    console.log(`[WA] Download media ${index} belum berhasil (${attempt}/5${lastError ? `: ${lastError.message}` : ''})`);
    await new Promise(resolve => setTimeout(resolve, 1500 * attempt));
  }

  throw lastError || new Error(`Media ${index} gagal diunduh`);
}

async function resolveGroupName(groupJid) {
  if (groupNameCache.has(groupJid)) return groupNameCache.get(groupJid);

  try {
    const metadata = await sock.groupMetadata(groupJid);
    const subject = metadata?.subject || groupJid;
    groupNameCache.set(groupJid, subject);
    persistGroups([{ jid: groupJid, name: subject, participantsCount: Array.isArray(metadata?.participants) ? metadata.participants.length : 0 }]);
    return subject;
  } catch (error) {
    console.log(`[WA] Gagal ambil nama grup ${groupJid}: ${error.message}`);
    return groupJid;
  }
}

function groupMatches(config, groupName) {
  const monitored = Array.isArray(config.monitoredGroups) ? config.monitoredGroups : [];
  const current = normalizeText(groupName);

  return monitored.some(name => {
    return groupNameMatches(current, name);
  });
}

async function fetchParticipatingGroups() {
  const participating = await sock.groupFetchAllParticipating();
  const groups = Object.entries(participating)
    .map(([jid, metadata]) => ({
      jid,
      name: metadata?.subject || jid,
      participantsCount: Array.isArray(metadata?.participants) ? metadata.participants.length : 0
    }))
    .sort((a, b) => a.name.localeCompare(b.name, 'id'));

  for (const group of groups) groupNameCache.set(group.jid, group.name);
  groupListCache = { expiresAt: Date.now() + 60000, groups };
  persistGroups(groups);

  return groups;
}

async function resolveChatTarget(target) {
  const raw = String(target || '').trim();
  if (!raw) return '';
  if (raw.includes('@')) return raw;

  const digits = raw.replace(/\D/g, '');
  if (digits.length >= 8 && !/[a-z]/i.test(raw)) {
    return `${digits}@s.whatsapp.net`;
  }

  for (const [jid, name] of groupNameCache.entries()) {
    if (groupNameMatches(name, raw)) return jid;
  }

  for (const group of loadPersistedGroups()) {
    if (groupNameMatches(group.name, raw)) return group.jid;
  }

  try {
    const groups = await fetchParticipatingGroups();
    const group = groups.find(item => groupNameMatches(item.name, raw));
    if (group) return group.jid;
  } catch (error) {
    console.log(`[WA] Gagal resolve grup "${raw}" dari server, pakai cache saja: ${error.message}`);
  }

  return '';
}

function isBotNotificationText(text) {
  const normalized = normalizeText(text).replace(/[*_~`]/g, '').replace(/\s+/g, ' ');

  return normalized.includes('info bot angin surga laravel')
    || (
      normalized.includes('rilis berita berhasil diproses')
      && normalized.includes('link posting baru')
      && normalized.includes('google sheets')
    );
}

async function sendToLaravel(draft) {
  const payload = {
    secret: bridgeSecret,
    group_name: draft.groupName,
    group_jid: draft.groupJid,
    sender_jid: draft.senderKey,
    text: draft.text,
    expected_media_count: draft.expectedMediaCount,
    media: draft.media
  };

  const response = await axios.post(laravelWebhookUrl, payload, {
    headers: {
      'Content-Type': 'application/json',
      'X-Angin-Surga-Secret': bridgeSecret
    },
    maxBodyLength: Infinity,
    maxContentLength: Infinity,
    timeout: 60000
  });

  console.log(`[WA] Webhook Laravel: ${response.status} ${response.data?.message || ''}`);
}

async function sendActivityToLaravel(message, groupJid, groupName, text, hasMedia) {
  const payload = {
    secret: bridgeSecret,
    event_type: 'activity',
    group_name: groupName,
    group_jid: groupJid,
    sender_jid: getSenderKey(message),
    message_id: message.key.id || null,
    text: text || null,
    has_media: Boolean(hasMedia)
  };

  await axios.post(laravelWebhookUrl, payload, {
    headers: {
      'Content-Type': 'application/json',
      'X-Angin-Surga-Secret': bridgeSecret
    },
    timeout: 5000
  });
}

async function processMessage(message) {
  if (!message.message) return;

  const groupJid = isGroupJid(message.key.remoteJid)
    ? message.key.remoteJid
    : (isGroupJid(message.message?.deviceSentMessage?.destinationJid)
      ? message.message.deviceSentMessage.destinationJid
      : '');
  if (!groupJid) return;

  const config = readConfig();
  if (!config.botActive) return;

  const groupName = await resolveGroupName(groupJid);
  if (!groupMatches(config, groupName)) return;

  const text = getText(message);
  const media = mediaContent(message);

  if (isBotNotificationText(text)) {
    console.log(`[WA] Notifikasi bot di grup "${groupName}" diabaikan supaya tidak diposting ulang.`);
    return;
  }

  if (!text && !media) {
    const contentKeys = Object.keys(unwrapContent(message.message) || {}).join(',');
    console.log(`[WA] Pesan non-teks/non-media di grup "${groupName}" diabaikan (keys: ${contentKeys || 'empty'}).`);
    return;
  }

  sendActivityToLaravel(message, groupJid, groupName, text, Boolean(media)).catch(error => {
    console.error(`[WA] Gagal kirim log aktivitas ke Laravel: ${error.message}`);
  });

  const senderKey = getSenderKey(message);
  const draftKey = `${groupJid}_${senderKey}`;
  let draft = pendingDrafts.get(draftKey);

  if (!draft) {
    draft = {
      groupJid,
      groupName,
      senderKey,
      text: '',
      media: [],
      mediaTasks: [],
      expectedMediaCount: 0,
      timer: null
    };
    pendingDrafts.set(draftKey, draft);
  }

  if (text && text.trim().length > 30 && text.length > draft.text.length) {
    draft.text = text;
  }

  if (mediaContent(message)) {
    const mediaIndex = draft.expectedMediaCount + 1;
    draft.expectedMediaCount++;
    console.log(`[WA] Media terdeteksi di grup "${groupName}", download langsung (${mediaIndex})...`);

    const task = downloadMedia(message, mediaIndex)
      .then(media => {
        draft.media.push({ index: mediaIndex, ...media });
        console.log(`[WA] Gambar ${mediaIndex} berhasil diunduh (${Math.round(media.size / 1024)} KB).`);
      })
      .catch(error => {
        console.error(`[WA] Gagal download media ${mediaIndex}: ${error.message}`);
      });

    draft.mediaTasks.push(task);
  }

  if (draft.timer) clearTimeout(draft.timer);
  draft.timer = setTimeout(async () => {
    pendingDrafts.delete(draftKey);

    if (draft.mediaTasks.length) {
      console.log(`[WA] Menunggu ${draft.mediaTasks.length} proses download media selesai...`);
      await Promise.allSettled(draft.mediaTasks);
    }

    draft.media.sort((a, b) => a.index - b.index);

    if (!draft.text) {
      console.log(`[WA] Draft grup "${groupName}" diabaikan karena tidak ada teks rilis.`);
      return;
    }

    try {
      await sendToLaravel(draft);
    } catch (error) {
      console.error(`[WA] Gagal kirim webhook Laravel: ${error.message}`);
    }
  }, groupingWaitMs);

  console.log(`[WA] Menerima bagian pesan dari ${message.key.fromMe ? 'ADMIN SENDIRI' : senderKey} di "${groupName}"`);
}

async function resolveWaWebVersion() {
  try {
    const live = await fetchLatestWaWebVersion();
    if (live?.isLatest && Array.isArray(live.version) && live.version.length === 3) {
      return { version: live.version, source: 'whatsapp' };
    }
  } catch {
    // fallback to Baileys bundled resolver
  }

  const fallback = await fetchLatestBaileysVersion();
  return { version: fallback.version, source: 'baileys-fallback' };
}

function stopOfflineDrain() {
  if (offlineDrainTimer) {
    clearInterval(offlineDrainTimer);
    offlineDrainTimer = null;
  }
}

async function startSocket() {
  if (restartingSocket) return;
  restartingSocket = true;
  clearTimeout(reconnectTimer);
  stopOfflineDrain();
  connectionStatus = 'connecting';

  try {
    const { state, saveCreds } = await useMultiFileAuthState(authDir);
    const { version, source } = await resolveWaWebVersion();
    console.log(`[WA] WhatsApp Web version ${version.join('.')} (${source}).`);

    sock = makeWASocket({
      auth: state,
      version,
      browser: Browsers.macOS('Desktop'),
      logger,
      markOnlineOnConnect: false,
      syncFullHistory: false
    });

    const currentSock = sock;
    sock.ev.on('creds.update', saveCreds);

    // Fix bug Baileys 7.0.0-rc13: Baileys hanya mengirim 1x offline_batch (100 item).
    // Jika antrean offline > 100 item, server WA menahan pesan live real-time sampai semua batch selesai.
    sock.ws.on('CB:ib,,offline_preview', node => {
      const previewAttrs = node?.content?.[0]?.attrs || {};
      console.log(`[WA] Offline preview diterima: ${JSON.stringify(previewAttrs)}. Memulai pengurasan batch offline...`);
      stopOfflineDrain();
      let extraBatches = 0;
      const maxExtraBatches = 60;

      offlineDrainTimer = setInterval(async () => {
        if (sock !== currentSock || !currentSock?.ws?.isOpen) {
          stopOfflineDrain();
          return;
        }
        extraBatches++;
        if (extraBatches > maxExtraBatches) {
          console.log('[WA] Batas pengurasan batch offline tercapai.');
          stopOfflineDrain();
          return;
        }
        try {
          console.log(`[WA] Mengirim permintaan offline_batch lanjutan (#${extraBatches})...`);
          await currentSock.sendNode({
            tag: 'ib',
            attrs: {},
            content: [{ tag: 'offline_batch', attrs: { count: '100' } }]
          });
        } catch (err) {
          console.error(`[WA] Gagal kirim offline_batch lanjutan: ${err.message}`);
          stopOfflineDrain();
        }
      }, 2500);
    });

    sock.ws.on('CB:ib,,offline', node => {
      stopOfflineDrain();
      const count = node?.content?.[0]?.attrs?.count || '0';
      console.log(`[WA] Antrean offline selesai (${count} item). Mode live real-time aktif!`);
    });

    sock.ev.on('connection.update', update => {
      const { connection, lastDisconnect, qr } = update;

      if (qr) {
        currentQr = qr;
        connectionStatus = 'qr';
        console.log('\n[WA] Scan QR berikut dari WhatsApp > Linked Devices:');
        qrcode.generate(qr, { small: true });
      }

      if (connection === 'open') {
        currentQr = null;
        connectionStatus = 'ready';
        connectedUser = sock.user || null;
        console.log('[WA] Baileys siap dan terhubung.');
      }

      if (connection === 'close') {
        stopOfflineDrain();
        const code = lastDisconnect?.error?.output?.statusCode;
        connectionStatus = 'disconnected';
        connectedUser = null;
        console.log(`[WA] Koneksi tertutup (${code || 'unknown'}).`);

        if (code === DisconnectReason.loggedOut) {
          connectionStatus = 'logout';
          currentQr = null;
          fs.rmSync(authDir, { recursive: true, force: true });
          fs.mkdirSync(authDir, { recursive: true });
          console.log('[WA] Sesi lama sudah logout. Menyiapkan QR baru otomatis...');
          reconnectTimer = setTimeout(() => startSocket().catch(console.error), 1500);
        } else {
          reconnectTimer = setTimeout(() => startSocket().catch(console.error), 5000);
        }
      }
    });

    sock.ev.on('messages.upsert', async ({ messages, type }) => {
      for (const message of messages) {
        const jid = message?.key?.remoteJid || '';
        const destJid = message?.message?.deviceSentMessage?.destinationJid || '';
        if (isGroupJid(jid) || isGroupJid(destJid) || message?.key?.fromMe) {
          const rawKeys = message?.message ? Object.keys(message.message).join(',') : 'none';
          console.log(`[WA-DEBUG] upsert type=${type} jid=${jid} dest=${destJid} fromMe=${Boolean(message?.key?.fromMe)} keys=${rawKeys} stub=${message?.messageStubType || ''}`);
        }
        if (type !== 'notify' && type !== 'append') continue;
        if (type === 'append') {
          const ts = Number(message?.messageTimestamp || 0);
          if (ts > 0 && (Date.now() / 1000 - ts) > 7200) {
            continue;
          }
        }
        await processMessage(message);
      }
    });
  } finally {
    restartingSocket = false;
  }
}

const app = express();
app.use(express.json({ limit: '80mb' }));

app.use((req, res, next) => {
  res.header('Access-Control-Allow-Origin', '*');
  res.header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
  res.header('Access-Control-Allow-Headers', 'Content-Type');
  if (req.method === 'OPTIONS') return res.sendStatus(204);
  next();
});

app.get('/status', async (req, res) => {
  const qrImage = currentQr
    ? await QRCode.toDataURL(currentQr, { margin: 1, scale: 6 })
    : null;

  res.json({
    status: connectionStatus,
    qr: currentQr,
    qrImage,
    user: connectedUser,
    number: connectedNumber(),
    name: connectedUser?.name || connectedUser?.verifiedName || null,
    webhook: laravelWebhookUrl,
    configPath,
    rootDir
  });
});

app.get('/groups', async (req, res) => {
  if (!sock || connectionStatus !== 'ready') {
    return res.status(503).json({ groups: [], message: 'WhatsApp belum ready' });
  }

  try {
    if (Date.now() < groupListCache.expiresAt) {
      return res.json({ groups: groupListCache.groups, cached: true });
    }

    const groups = await fetchParticipatingGroups();
    res.json({ groups });
  } catch (error) {
    const cached = loadPersistedGroups();
    if (cached.length) {
      groupListCache = { expiresAt: Date.now() + 30000, groups: cached };
      return res.json({ groups: cached, cached: true, warning: error.message });
    }

    res.json({ groups: [], cached: true, warning: error.message });
  }
});

app.post('/logout', async (req, res) => {
  if ((req.body?.secret || '') !== bridgeSecret) {
    return res.status(401).json({ success: false, message: 'Unauthorized' });
  }

  try {
    clearTimeout(reconnectTimer);
    if (sock) {
      await sock.logout().catch(() => {});
      sock.end?.();
    }

    sock = null;
    currentQr = null;
    connectedUser = null;
    connectionStatus = 'logout';
    fs.rmSync(authDir, { recursive: true, force: true });
    fs.mkdirSync(authDir, { recursive: true });

    setTimeout(() => {
      restartingSocket = false;
      startSocket().catch(error => console.error('[WA] Gagal start ulang setelah logout:', error));
    }, 1500);

    res.json({ success: true, message: 'WhatsApp logout. QR baru akan muncul sebentar lagi.' });
  } catch (error) {
    res.status(500).json({ success: false, message: error.message });
  }
});

app.post('/send-message', async (req, res) => {
  if ((req.body?.secret || '') !== bridgeSecret) {
    return res.status(401).json({ success: false, message: 'Unauthorized' });
  }

  if (!sock || connectionStatus !== 'ready') {
    return res.status(503).json({ success: false, message: 'WhatsApp belum ready' });
  }

  const target = await resolveChatTarget(req.body?.to);

  if (!target || target === '@s.whatsapp.net') {
    return res.status(422).json({ success: false, message: 'Target/grup tidak ditemukan' });
  }

  await sock.sendMessage(target, { text: String(req.body?.message || '') });
  res.json({ success: true, message: 'Terkirim', to: target });
});

app.get('/folder-picker-launch', (req, res) => {
  const currentPath = req.query.path || 'C:\\';
  const storageDir = path.resolve(rootDir, 'storage');
  const triggerFile = path.join(storageDir, 'folder-picker-trigger.json');
  const resultFile = path.join(storageDir, 'folder-picker-result.json');
  fs.mkdirSync(storageDir, { recursive: true });
  try { fs.unlinkSync(resultFile); } catch {}
  try {
    fs.writeFileSync(triggerFile, JSON.stringify({ path: currentPath, ts: Date.now() }));
    console.log('[FOLDER] Trigger file written, menunggu watcher...');
    res.json({ ok: true, message: 'Dialog folder sedang dibuka...' });
  } catch (err) {
    console.error('[FOLDER] Gagal tulis trigger:', err.message);
    res.json({ ok: false, message: err.message });
  }
});

app.get('/folder-picker', (req, res) => {
  res.send(`<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Pilih Folder</title>
<style>body{font-family:Segoe UI,sans-serif;display:flex;justify-content:center;align-items:center;height:100vh;margin:0;background:#1a1a2e;color:#e0e0e0}
.box{text-align:center;padding:40px;background:#16213e;border-radius:12px;max-width:500px}
.box h2{color:#00d4ff}.box p{color:#aaa;margin:15px 0}
.spinner{border:4px solid #333;border-top:4px solid #00d4ff;border-radius:50%;width:40px;height:40px;animation:spin 1s linear infinite;margin:20px auto}
@keyframes spin{to{transform:rotate(360deg)}}</style></head>
<body><div class="box"><h2>Memilih Folder</h2>
<div class="spinner"></div>
<p>Menunggu Anda memilih folder...</p>
<p id="status" style="color:#888;font-size:13px">Dialog folder akan muncul sebentar lagi</p>
</div></body></html>`);
});

app.get('/folder-picker-confirm', (req, res) => {
  const selectedPath = req.query.path || '';
  const resultFile = path.resolve(rootDir, 'storage', 'folder-picker-result.json');
  try {
    fs.writeFileSync(resultFile, JSON.stringify({ success: true, cancelled: false, path: selectedPath }));
  } catch {}

  res.send(`<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Folder Dipilih</title>
<style>body{font-family:Segoe UI,sans-serif;display:flex;justify-content:center;align-items:center;height:100vh;margin:0;background:#1a1a2e;color:#e0e0e0}
.box{text-align:center;padding:40px;background:#16213e;border-radius:12px;max-width:500px}
.box h2{color:#00d4ff}.box p{word-break:break-all;color:#aaa;margin:15px 0}
.box button{padding:10px 30px;background:#00d4ff;color:#000;border:none;border-radius:6px;font-size:14px;cursor:pointer;margin-top:10px}</style></head>
<body><div class="box"><h2>Folder Dipilih</h2>
<p>${selectedPath.replace(/</g,'&lt;')}</p>
<p style="color:#4caf50">Silakan tutup tab ini.</p>
<button onclick="window.close()">Tutup</button></div></body></html>`);
});

app.get('/folder-picker-result', (req, res) => {
  const resultFile = path.resolve(rootDir, 'storage', 'folder-picker-result.json');
  try {
    if (fs.existsSync(resultFile)) {
      const data = JSON.parse(fs.readFileSync(resultFile, 'utf8'));
      res.json(data);
    } else {
      res.json({ pending: true });
    }
  } catch {
    res.json({ pending: true });
  }
});

app.listen(port, () => {
  console.log(`[WA] Baileys bridge listening on http://127.0.0.1:${port}`);
  startSocket().catch(error => {
    console.error('[WA] Gagal start socket:', error);
    process.exitCode = 1;
  });
});
