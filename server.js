const express = require('express');
const { Client, LocalAuth } = require('whatsapp-web.js');
const qrcode = require('qrcode');
const axios = require('axios');
const fs = require('fs');
const path = require('path');

const app = express();
const PORT = 8181;

app.use(express.json());
app.use(express.static(path.join(__dirname, 'public')));

// Global state variables
let waStatus = 'disconnected'; // disconnected, qr, connecting, ready
let qrCodeBase64 = null;
let loggedInUser = null;
const transactionLogs = [];

// Helper to write to logs
function addLog(type, text) {
  const timestamp = new Date().toLocaleTimeString();
  const logItem = { timestamp, type, text };
  transactionLogs.push(logItem);
  if (transactionLogs.length > 200) transactionLogs.shift();
  console.log(`[${type.toUpperCase()}] ${text}`);
}

// Config file path
const CONFIG_PATH = path.join(__dirname, 'config.json');

// Read config safely
function readConfig() {
  try {
    if (fs.existsSync(CONFIG_PATH)) {
      return JSON.parse(fs.readFileSync(CONFIG_PATH, 'utf8'));
    }
  } catch (err) {
    addLog('error', `Gagal membaca config: ${err.message}`);
  }
  return { botActive: true, defaultAuthor: 'Kurnia', monitoredGroups: [], websites: [] };
}

// Save config safely
function saveConfig(config) {
  try {
    fs.writeFileSync(CONFIG_PATH, JSON.stringify(config, null, 2), 'utf8');
    return true;
  } catch (err) {
    addLog('error', `Gagal menyimpan config: ${err.message}`);
    return false;
  }
}

// REST APIs
app.get('/api/status', (req, res) => {
  res.json({
    status: waStatus,
    qr: qrCodeBase64,
    user: loggedInUser
  });
});

app.get('/api/config', (req, res) => {
  res.json(readConfig());
});

app.post('/api/config', (req, res) => {
  const newConfig = req.body;
  if (saveConfig(newConfig)) {
    res.json({ success: true, message: 'Config berhasil disimpan!' });
  } else {
    res.status(500).json({ success: false, message: 'Gagal menyimpan config.' });
  }
});

app.get('/api/logs', (req, res) => {
  res.json(transactionLogs);
});

// Helper to choose URL format based on website settings
function pilihFormatLink(baseUrl, slug, dateObj, linkFormat) {
  if (linkFormat === 'year_month_day') {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${baseUrl}/index.php/${y}/${m}/${d}/${slug}/`;
  }
  return `${baseUrl}/${slug}/`;
}

// Helper to format WA markup
function formatWaFormatting(text) {
  if (!text) return '';
  return text
    .replace(/\*+(.*?)\*+/g, '<b>$1</b>')         // Bold *text*
    .replace(/_+(.*?)_+/g, '<i>$1</i>')            // Italic _text_
    .replace(/~+(.*?)~+/g, '<del>$1</del>')        // Strikethrough ~text~
    .replace(/`{3}([\s\S]*?)`{3}/g, '<code>$1</code>') // Code block ```text```
    .replace(/\n/g, '<br>');                       // Newlines
}

// Convert WA formatting elements to clean WordPress HTML
function waToHtml(text) {
  return `<div style="font-size: 14px;">${formatWaFormatting(text)}</div>`;
}

// Format local timezone ISO string without hyphens for XML-RPC compatibility (YYYYMMDDTHH:mm:ss)
function toLocalIsoString(date) {
  const pad = (num) => String(num).padStart(2, '0');
  const y = date.getFullYear();
  const m = pad(date.getMonth() + 1);
  const d = pad(date.getDate());
  const h = pad(date.getHours());
  const min = pad(date.getMinutes());
  const s = pad(date.getSeconds());
  return `${y}${m}${d}T${h}:${min}:${s}`;
}

// Indonesian month mapping for date parser
const INDO_MONTHS = {
  januari: 0, februari: 1, maret: 2, april: 3, mei: 4, juni: 5,
  juli: 6, agustus: 7, september: 8, oktober: 9, november: 10, desember: 11
};

// Parse date from Indonesian text format and preserve current system time
function parseIndoDate(bodyText) {
  const dateRegex = /(?:[A-Za-z\s]+)?\s*,\s*(\d{1,2})\s+(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+(\d{4})/i;
  const match = bodyText.match(dateRegex);
  const now = new Date();
  if (match) {
    const day = parseInt(match[1], 10);
    const monthName = match[2].toLowerCase();
    const year = parseInt(match[3], 10);
    const month = INDO_MONTHS[monthName];
    return new Date(year, month, day, now.getHours(), now.getMinutes(), now.getSeconds());
  }
  return now; // Fallback to current date
}

// Extract clean slug
function buatSlug(judul) {
  return judul.toLowerCase()
    .replace(/[^a-z0-9\s-]/g, '')
    .trim()
    .replace(/\s+/g, '-');
}

// Auto-Parsing incoming press release texts
function parsePressRelease(messageText) {
  // 1. Cut off Narahubung / Sekilas Tentang
  let cleanText = messageText;
  const cutIndex = cleanText.search(/(?:Narahubung|Narahubung:|Sekilas Tentang)/i);
  if (cutIndex !== -1) {
    cleanText = cleanText.substring(0, cutIndex).trim();
  }

  // 2. Split lines (preserve empty lines for paragraph boundary detection)
  const lines = cleanText.split('\n').map(l => l.trim());
  let title = 'Press Release Auto-Post';
  let contentStartIndex = 0;

  // Find the first line that is completely wrapped in bold markup (*)
  let foundTitleIndex = -1;
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];
    if (line.startsWith('*') && line.endsWith('*') && line.length > 5) {
      title = line.replace(/\*/g, '').trim();
      title = title.replace(/\.+$/, '').trim(); // Strip trailing period(s)
      foundTitleIndex = i;
      break;
    }
  }

  if (foundTitleIndex !== -1) {
    // Content starts after the bold title line
    contentStartIndex = foundTitleIndex + 1;
  } else if (lines.length > 0) {
    const nonEmptyLines = lines.filter(Boolean);
    if (nonEmptyLines.length > 0) {
      const firstLine = nonEmptyLines[0];
      // Check if the first line is a document code/number (e.g. contains slashes, starts with Press Release, No., etc.)
      const isDocCode = 
        /^(?:press\s+release|siaran\s+pers|info\s+pers)\b/i.test(firstLine) ||
        /^(?:no\.?|nomor)\b.*\/\d{4}/i.test(firstLine) ||
        /\b\d+[\w.-]*\/[A-Za-z\d._/-]+\/\d{4}\b/.test(firstLine);
      
      if (isDocCode && nonEmptyLines.length > 1) {
        title = nonEmptyLines[1].replace(/\*+/g, '').trim();
        title = title.replace(/\.+$/, '').trim(); // Strip trailing period(s)
        contentStartIndex = lines.indexOf(nonEmptyLines[1]) + 1;
      } else {
        title = firstLine.replace(/\*+/g, '').trim();
        title = title.replace(/\.+$/, '').trim(); // Strip trailing period(s)
        contentStartIndex = lines.indexOf(firstLine) + 1;
      }
    }
  }

  const contentBody = lines.slice(contentStartIndex).join('\n').trim();
  return { title, contentBody };
}

// Extract tags from title
function ekstrakTagDariJudul(title) {
  const defaultTags = ['news', 'tech', 'pln'];
  if (!title) return defaultTags;
  
  const words = title.toLowerCase()
    .replace(/[^a-z0-9\s]/g, ' ')
    .split(/\s+/)
    .map(w => w.trim())
    .filter(w => w.length > 4); // Filter out short words (length <= 4)
    
  const stopwords = new Set([
    'dalam', 'untuk', 'dengan', 'adalah', 'bahwa', 'yaitu', 'yakni',
    'antara', 'tentang', 'seperti', 'melalui', 'secara', 'terhadap',
    'karena', 'sehingga', 'melakukan', 'tersebut', 'kembali', 'menjadi',
    'kepada', 'berada', 'melalui', 'selama'
  ]);
  
  const relevantWords = words.filter(w => !stopwords.has(w));
  const allTags = [...defaultTags, ...relevantWords];
  return Array.from(new Set(allTags));
}


// Helper to format the first paragraph to bold the date header (e.g. Jakarta, 29 Juni 2026 – )
function formatFirstParagraph(paragraphText) {
  const dateHeaderRegex = /^([A-Za-z\s]+,\s*\d{1,2}\s+(?:Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+\d{4})\s*(?:-|–|—)\s*(.+)$/i;
  const match = paragraphText.match(dateHeaderRegex);
  if (match) {
    return `<b>${match[1]}</b> – ${match[2]}`;
  }
  return paragraphText;
}

// Convert paragraphs separated by double newlines into HTML wrapping p-tags, with image in the middle
function convertParagraphsToHtml(contentBody, embedHtml) {
  const paragraphs = contentBody.split(/\n\s*\n/).map(p => p.trim()).filter(Boolean);
  
  // Format the first paragraph to automatically bold the date header
  if (paragraphs.length > 0) {
    paragraphs[0] = formatFirstParagraph(paragraphs[0]);
  }
  
  const formattedParagraphs = paragraphs.map(p => `<p>${formatWaFormatting(p)}</p>`);
  
  if (embedHtml && formattedParagraphs.length > 0) {
    const middleIndex = Math.floor(formattedParagraphs.length / 2);
    formattedParagraphs.splice(middleIndex, 0, embedHtml);
  }
  
  return `<div style="font-size: 14px; line-height: 1.6;">${formattedParagraphs.join('\n')}</div>`;
}

// Raw WordPress XML-RPC upload media client
async function uploadMediaXmlRpc(url, username, password, filename, mimeType, base64Bits) {
  const xmlPayload = `<?xml version="1.0"?>
  <methodCall>
    <methodName>wp.uploadFile</methodName>
    <params>
      <param><value><int>1</int></value></param>
      <param><value><string>${username}</string></value></param>
      <param><value><string>${password}</string></value></param>
      <param><value>
        <struct>
          <member><name>name</name><value><string>${filename}</string></value></member>
          <member><name>type</name><value><string>${mimeType}</string></value></member>
          <member><name>bits</name><value><base64>${base64Bits}</base64></value></member>
          <member><name>overwrite</name><value><boolean>1</boolean></value></member>
        </struct>
      </value></param>
    </params>
  </methodCall>`;

  try {
    const response = await axios.post(url, xmlPayload, { headers: { 'Content-Type': 'text/xml' } });
    const matchId = response.data.match(/<name>id<\/name><value><string>(\d+)<\/string><\/value>/) || response.data.match(/<name>id<\/name><value><int>(\d+)<\/int><\/value>/);
    const matchUrl = response.data.match(/<name>url<\/name><value><string>(https?:\/\/[^<]+)<\/string><\/value>/);
    
    if (matchId && matchUrl) {
      return { id: parseInt(matchId[1]), url: matchUrl[1] };
    }
    addLog('error', `Media upload response parsing failed for ${url}`);
  } catch (err) {
    addLog('error', `XML-RPC media upload failed for ${url}: ${err.message}`);
  }
  return null;
}

// Raw WordPress XML-RPC post publication client
async function createPostXmlRpc(url, username, password, title, contentHtml, slug, category, tags, thumbnailId, publishDate) {
  const dateIso = toLocalIsoString(publishDate || new Date());
  const tagsXml = (tags || []).map(t => `<value><string>${t}</string></value>`).join('');
  
  const xmlPayload = `<?xml version="1.0"?>
  <methodCall>
    <methodName>wp.newPost</methodName>
    <params>
      <param><value><int>1</int></value></param>
      <param><value><string>${username}</string></value></param>
      <param><value><string>${password}</string></value></param>
      <param><value>
        <struct>
          <member><name>post_type</name><value><string>post</string></value></member>
          <member><name>post_status</name><value><string>publish</string></value></member>
          <member><name>post_title</name><value><string>${title}</string></value></member>
          <member><name>post_content</name><value><string><![CDATA[${contentHtml}]]></string></value></member>
          <member><name>post_name</name><value><string>${slug}</string></value></member>
          <member><name>post_thumbnail</name><value><int>${thumbnailId}</int></value></member>
          <member><name>post_date</name><value><dateTime.iso8601>${dateIso}</dateTime.iso8601></value></member>
          <member><name>terms_names</name><value>
            <struct>
              <member><name>category</name><value><array><data><value><string>${category}</string></value></data></array></value></member>
              <member><name>post_tag</name><value><array><data>${tagsXml}</data></array></value></member>
            </struct>
          </value></member>
        </struct>
      </value></param>
    </params>
  </methodCall>`;

  try {
    const response = await axios.post(url, xmlPayload, { headers: { 'Content-Type': 'text/xml' } });
    const matchId = response.data.match(/<value>(?:\s*<(?:int|string)>)?\s*(\d+)\s*(?:<\/(?:int|string)>)?\s*<\/value>/i);
    if (matchId) {
      return matchId[1];
    }
    addLog('error', `XML-RPC post creation response failed to parse ID for ${url}`);
  } catch (err) {
    addLog('error', `XML-RPC post creation failed for ${url}: ${err.message}`);
  }
  return null;
}

// Fetch the actual post slug and link from WordPress
async function getPostLinkXmlRpc(url, username, password, postId, parsedDate, fallbackSlug, linkFormat) {
  const xmlPayload = `<?xml version="1.0"?>
  <methodCall>
    <methodName>wp.getPost</methodName>
    <params>
      <param><value><int>1</int></value></param>
      <param><value><string>${username}</string></value></param>
      <param><value><string>${password}</string></value></param>
      <param><value><string>${postId}</string></value></param>
    </params>
  </methodCall>`;
  
  try {
    const response = await axios.post(url, xmlPayload, { headers: { 'Content-Type': 'text/xml' } });
    
    // Extract actual slug (post_name)
    const matchSlug = response.data.match(/<name>post_name<\/name><value><string>(.*?)<\/string><\/value>/);
    const matchLink = response.data.match(/<name>link<\/name><value><string>(https?:\/\/[^<]+)<\/string><\/value>/);
    
    const baseUrl = url.replace('/xmlrpc.php', '');
    
    if (matchSlug && matchSlug[1]) {
      const actualSlug = matchSlug[1].trim();
      // Generate pretty permalink using actual slug (which contains the correct suffix e.g., slug-2)
      return pilihFormatLink(baseUrl, actualSlug, parsedDate, linkFormat);
    }
    
    // Fallback: If post_name not found, use parsed link if it's not plain format (?p=)
    if (matchLink && matchLink[1] && !matchLink[1].includes('?p=')) {
      return matchLink[1];
    }
  } catch (err) {
    addLog('error', `Gagal mengambil info posting untuk ID ${postId} di ${url}: ${err.message}`);
  }
  
  // Final fallback using baseline slug
  const baseUrl = url.replace('/xmlrpc.php', '');
  return pilihFormatLink(baseUrl, fallbackSlug, parsedDate, linkFormat);
}

// Submit link to Google Sheet (using FormResponse endpoint)
async function submitToGoogleForm(nama, tanggal, judul, link) {
  const formUrl = 'https://docs.google.com/forms/d/e/1FAIpQLScwyGGUm1i-35Os6BMqYiTTPqxY6UtY3dLrpaWJUk8sY-PqYA/formResponse';
  const data = new URLSearchParams({
    'entry.609826128': nama,
    'entry.726004286': tanggal,
    'entry.959984559': judul,
    'entry.393130259': link
  });

  try {
    const res = await axios.post(formUrl, data.toString(), {
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }
    });
    return res.status === 200;
  } catch (err) {
    addLog('error', `Google Sheet submission failed for ${link}: ${err.message}`);
    return false;
  }
}

const delay = (ms) => new Promise(resolve => setTimeout(resolve, ms));
const GROUPING_WAIT_MS = 5000;

function extensionFromMimeType(mimetype) {
  const mime = (mimetype || '').split(';')[0].trim().toLowerCase();
  const map = {
    'image/jpeg': 'jpg',
    'image/jpg': 'jpg',
    'image/png': 'png',
    'image/webp': 'webp',
    'image/gif': 'gif'
  };
  return map[mime] || 'jpg';
}

function safeMediaFilename(media, fallbackName) {
  const ext = extensionFromMimeType(media && media.mimetype);
  let filename = (media && media.filename) || `${fallbackName}.${ext}`;
  filename = filename.replace(/[\\/:*?"<>|]/g, '_');
  if (!/\.[a-z0-9]{2,5}$/i.test(filename)) {
    filename += `.${ext}`;
  }
  return filename;
}

function isLikelyMediaMessage(msg) {
  const data = msg && msg._data ? msg._data : {};
  return Boolean(
    msg && (
      msg.hasMedia ||
      ['image', 'video', 'document', 'sticker'].includes(msg.type) ||
      data.isMedia ||
      data.mediaKey ||
      data.directPath ||
      data.deprecatedMms3Url ||
      data.mimetype
    )
  );
}

function hasValidMediaData(media) {
  return Boolean(media && media.data && media.data.length > 100);
}

function getMessageKeyCandidates(msg) {
  const keys = [
    msg && msg.id && msg.id._serialized,
    msg && msg._data && msg._data.id && msg._data.id._serialized,
    msg && msg.id && msg.id.id,
    msg && msg._data && msg._data.id && msg._data.id.id
  ];

  return [...new Set(keys.filter(Boolean))];
}

async function downloadMediaViaPage(msg) {
  if (!msg || !msg.id || !msg.id._serialized || !msg.client || !msg.client.pupPage) {
    return null;
  }

  const msgKeys = getMessageKeyCandidates(msg);

  return msg.client.pupPage.evaluate(async (keys) => {
    if (!window.WWebJS || !window.WWebJS.arrayBufferToBase64Async) {
      return null;
    }

    const wait = (ms) => new Promise(resolve => setTimeout(resolve, ms));

    async function findMessage() {
      const { Msg } = window.require('WAWebCollections');

      for (const key of keys) {
        try {
          const found = Msg.get(key);
          if (found) return found;
        } catch (err) {
          // Try the next key.
        }
      }

      for (const key of keys) {
        try {
          const found = (await Msg.getMessagesById([key]))?.messages?.[0];
          if (found) return found;
        } catch (err) {
          // Try the next key.
        }
      }

      return null;
    }

    function normalizeBlob(blobLike) {
      if (!blobLike) return null;
      try {
        if (typeof blobLike.forceToBlob === 'function') return blobLike.forceToBlob();
        if (blobLike instanceof Blob) return blobLike;
        if (typeof blobLike.arrayBuffer === 'function') return blobLike;
      } catch (err) {
        return null;
      }

      return null;
    }

    function readCachedBlob(rawMsg) {
      try {
        const cache = window.require('WAWebMediaInMemoryBlobCache').InMemoryMediaBlobCache;
        const cached = normalizeBlob(cache.get(rawMsg.mediaObject?.filehash || rawMsg.filehash));
        if (cached) return cached;
      } catch (err) {
        // Continue to mediaObject fallback.
      }

      try {
        const mediaBlob = rawMsg.mediaObject?.mediaBlob || rawMsg.mediaData?.mediaBlob;
        return normalizeBlob(mediaBlob);
      } catch (err) {
        return null;
      }
    }

    const rawMsg = await findMessage();
    if (!rawMsg) return null;

    let blob = readCachedBlob(rawMsg);

    if (!blob) {
      try {
        await rawMsg.downloadMedia({
          downloadEvenIfExpensive: true,
          rmrReason: 1,
          isUserInitiated: true
        });
      } catch (err) {
        // WhatsApp Web sometimes throws a minified "r" while still filling the media cache.
      }

      for (let i = 0; i < 12 && !blob; i++) {
        await wait(500);
        blob = readCachedBlob(rawMsg);
      }
    }

    if (!blob || typeof blob.arrayBuffer !== 'function') return null;

    const data = await window.WWebJS.arrayBufferToBase64Async(await blob.arrayBuffer());

    return {
      data,
      mimetype: rawMsg.mimetype || blob.type,
      filename: rawMsg.filename,
      filesize: rawMsg.size || blob.size
    };
  }, msgKeys);
}

async function downloadMessageMediaWithRetry(msg, mediaIndex) {
  const maxAttempts = 5;
  const fallbackName = `wa_attachment_${mediaIndex}_${Date.now()}`;

  for (let attempt = 1; attempt <= maxAttempts; attempt++) {
    let media = null;
    let lastError = '';

    try {
      media = await msg.downloadMedia();
    } catch (err) {
      lastError = err.message;
    }

    if (!hasValidMediaData(media)) {
      try {
        media = await downloadMediaViaPage(msg);
      } catch (err) {
        lastError = lastError ? `${lastError}; fallback: ${err.message}` : err.message;
      }
    }

    if (hasValidMediaData(media)) {
      return {
        index: mediaIndex,
        data: media.data,
        mimetype: media.mimetype || 'image/jpeg',
        filename: safeMediaFilename(media, fallbackName),
        caption: msg.body || ''
      };
    }

    addLog(
      'bot',
      `Download media ${mediaIndex} belum berhasil (percobaan ${attempt}/${maxAttempts}${lastError ? `: ${lastError}` : ''}).`
    );

    if (attempt < maxAttempts) {
      await delay(1500 * attempt);
    }
  }

  return null;
}

async function getGroupContextFromMessage(msg) {
  const remoteJid = (msg.id && msg.id.remote) || '';
  const groupJid = [remoteJid, msg.from, msg.to]
    .find(jid => typeof jid === 'string' && jid.endsWith('@g.us'));

  let chatName = '';
  let chatIdSerialized = groupJid || '';

  try {
    const chat = await msg.getChat();
    if (chat && chat.isGroup) {
      chatName = (chat.name || '').trim();
      chatIdSerialized = (chat.id && chat.id._serialized) || chatIdSerialized;
      return { chatName, chatIdSerialized };
    }
  } catch (err) {
    // Fall back to raw message data below.
  }

  if (!groupJid) return null;

  try {
    const chat = await client.getChatById(groupJid);
    if (chat && chat.isGroup) {
      chatName = (chat.name || '').trim();
      chatIdSerialized = (chat.id && chat.id._serialized) || groupJid;
      return { chatName, chatIdSerialized };
    }
  } catch (err) {
    // Some forwarded/self messages cannot resolve chat immediately.
  }

  if (msg._data) {
    chatName = (
      msg._data.chatName ||
      msg._data.formattedTitle ||
      msg._data.name ||
      ''
    ).trim();
  }

  return { chatName, chatIdSerialized: chatIdSerialized || groupJid };
}

// Background handler for auto-processing WhatsApp message
// Background handler for auto-processing grouped WhatsApp messages
async function handleGroupedPosting(textMsg, mediaData, groupName, expectedMediaCount = 0) {
  const config = readConfig();
  addLog('bot', `Mulai memproses pesan rilis dari grup "${groupName}"...`);
  
  const parsed = parsePressRelease(textMsg.body);
  const parsedDate = parseIndoDate(textMsg.body);
  const slug = buatSlug(parsed.title);
  
  addLog('bot', `Judul Rilis hasil ekstrak: "${parsed.title}"`);
  addLog('bot', `Tanggal Rilis hasil ekstrak: ${parsedDate.toDateString()}`);

  const uploadedMedia = (mediaData || [])
    .slice()
    .sort((a, b) => (a.index || 0) - (b.index || 0));

  if (expectedMediaCount > 0 && uploadedMedia.length === 0) {
    addLog('error', `Posting dibatalkan: ${expectedMediaCount} media terdeteksi, tapi tidak ada gambar yang berhasil diunduh.`);
    return;
  }

  if (expectedMediaCount > uploadedMedia.length) {
    addLog('error', `Sebagian gambar gagal diunduh: berhasil ${uploadedMedia.length}/${expectedMediaCount}. Posting dilanjutkan dengan gambar yang tersedia.`);
  }

  const activeWebsites = config.websites.filter(w => w.active);
  if (activeWebsites.length === 0) {
    addLog('bot', 'Tidak ada website WordPress aktif yang terkonfigurasi untuk auto-posting.');
    return;
  }

  const successLinks = [];

  // Loop through websites to upload media and post content
  for (const site of activeWebsites) {
    try {
      const siteUploadedFiles = [];
      
      // Upload media to this site if available
      for (let j = 0; j < uploadedMedia.length; j++) {
        const file = uploadedMedia[j];
        addLog('bot', `Mengupload gambar ${j + 1} ke ${site.url}...`);
        const resMedia = await uploadMediaXmlRpc(
          site.url, site.username, site.password,
          file.filename, file.mimetype, file.data
        );
        if (resMedia) {
          siteUploadedFiles.push({
            id: resMedia.id,
            url: resMedia.url,
            caption: file.caption
          });
          addLog('bot', `Gambar ${j + 1} berhasil diupload ke ${site.url} (Media ID: ${resMedia.id})`);
        }
      }

      // First image is the featured image (thumbnail)
      const thumbnailId = siteUploadedFiles.length > 0 ? siteUploadedFiles[0].id : 0;
      
      // Embed exactly 1 image (the second uploaded image) at the middle of the article
      let embedHtml = '';
      if (siteUploadedFiles.length > 1) {
        const file = siteUploadedFiles[1]; // Get only the second image
        const captionText = file.caption ? formatWaFormatting(file.caption) : '';
        embedHtml = `<div style="text-align: center; margin: 20px 0;">
          <img src="${file.url}" style="max-width: 100%; height: auto; border-radius: 6px;" alt="Image"><br>
          <span style="font-size: 11px; font-style: italic; color: #666; display: block; margin-top: 5px;">${captionText}</span>
        </div>`;
      }

      const finalContentHtml = convertParagraphsToHtml(parsed.contentBody, embedHtml);

      // Create post on this site
      addLog('bot', `Membuat posting rilis berita di ${site.url}...`);
      const dynamicTags = ekstrakTagDariJudul(parsed.title);
      const postId = await createPostXmlRpc(
        site.url, site.username, site.password,
        parsed.title, finalContentHtml, slug,
        'News', dynamicTags, thumbnailId, parsedDate
      );
      
      if (postId) {
        addLog('bot', `Mengambil link rilis final dari situs ${site.url}...`);
        const realLink = await getPostLinkXmlRpc(site.url, site.username, site.password, postId, parsedDate, slug, site.linkFormat);
        successLinks.push(realLink);
        addLog('success', `Rilis sukses diposting: ${realLink}`);
      }
    } catch (siteErr) {
      addLog('error', `Gagal memproses situs ${site.url}: ${siteErr.message}`);
    }
  }

  if (successLinks.length === 0) {
    addLog('bot', 'Tidak ada rilis berita yang sukses terposting ke WordPress.');
    return;
  }

  // Auto-submit links to Google Sheets
  addLog('bot', `Mengirim ${successLinks.length} link berita ke Google Sheet...`);
  const dateStr = parsedDate.toISOString().split('T')[0]; // YYYY-MM-DD
  let gformSuccessCount = 0;

  for (const link of successLinks) {
    const gformOk = await submitToGoogleForm(config.defaultAuthor, dateStr, parsed.title, link);
    if (gformOk) {
      gformSuccessCount++;
    }
    // Delay 300ms
    await new Promise(r => setTimeout(r, 300));
  }

  addLog('success', `Proses rilis selesai. ${successLinks.length} posting terbit, ${gformSuccessCount} link terkirim ke Google Sheets.`);

  // Send WhatsApp success notification if a number is registered
  const notifyNum = config.notificationNumber ? config.notificationNumber.trim() : '';
  if (notifyNum && waStatus === 'ready') {
    let cleanedNum = notifyNum.replace(/\D/g, '');
    if (cleanedNum.startsWith('0')) {
      cleanedNum = '62' + cleanedNum.substring(1);
    }
    const chatId = cleanedNum + '@c.us';
    
    let waMsg = `*INFO BOT ANGIN SURGA V2*\n\n`;
    waMsg += `Rilis berita berhasil diposting dan dikirim ke Google Sheets!\n\n`;
    waMsg += `*Judul:* ${parsed.title}\n`;
    waMsg += `*Tanggal:* ${parsedDate.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}\n\n`;
    waMsg += `*Link Hasil Posting:*\n`;
    successLinks.forEach((link, idx) => {
      waMsg += `${idx + 1}. ${link}\n`;
    });
    waMsg += `\nTotal: ${successLinks.length} posting terbit & ${gformSuccessCount} link terkirim ke Google Sheets.`;
    
    try {
      addLog('bot', `Mengirim notifikasi WhatsApp ke ${cleanedNum}...`);
      await client.sendMessage(chatId, waMsg);
      addLog('success', `Notifikasi WhatsApp terkirim ke ${cleanedNum}`);
    } catch (waErr) {
      addLog('error', `Gagal mengirim notifikasi WhatsApp: ${waErr.message}`);
    }
  }
}

// Helper to find Chrome path on Windows for portable execution
function findChromeWindows() {
  const commonPaths = [
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
    path.join(process.env.LOCALAPPDATA || '', 'Google\\Chrome\\Application\\chrome.exe')
  ];
  for (const p of commonPaths) {
    if (fs.existsSync(p)) {
      return p;
    }
  }
  return null;
}

const chromePath = findChromeWindows();
const puppeteerOptions = {
  headless: true,
  args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-gpu']
};

if (chromePath) {
  puppeteerOptions.executablePath = chromePath;
  console.log(`[INFO] Menggunakan executable Chrome lokal: ${chromePath}`);
} else {
  console.log('[INFO] Executable Chrome lokal tidak ditemukan. Menggunakan bawaan Puppeteer.');
}

// Initialise WhatsApp Web Client
const client = new Client({
  authStrategy: new LocalAuth(),
  puppeteer: puppeteerOptions
});

client.on('qr', (qr) => {
  waStatus = 'qr';
  qrcode.toDataURL(qr, (err, url) => {
    if (err) {
      addLog('error', 'Gagal memproduksi QR Code.');
      qrCodeBase64 = null;
    } else {
      qrCodeBase64 = url;
      addLog('whatsapp', 'QR Code baru terbuat. Silakan scan di dashboard.');
    }
  });
});

client.on('connecting', () => {
  waStatus = 'connecting';
  qrCodeBase64 = null;
  addLog('whatsapp', 'Menghubungkan ke WhatsApp Web...');
});

client.on('ready', async () => {
  waStatus = 'ready';
  qrCodeBase64 = null;
  loggedInUser = client.info.pushname || client.info.wid.user;
  addLog('whatsapp', `WhatsApp siap! Terhubung sebagai: ${loggedInUser} (${client.info.wid.user})`);
});

client.on('disconnected', (reason) => {
  waStatus = 'disconnected';
  qrCodeBase64 = null;
  loggedInUser = null;
  addLog('whatsapp', `WhatsApp terputus: ${reason}`);
});

// Pending message drafts queue for grouping media and text
const pendingDrafts = {};
const pendingOwnMediaUploads = new Map();

async function downloadAndStoreDraftMedia(msg, draft, mediaIndex) {
  const media = await downloadMessageMediaWithRetry(msg, mediaIndex);
  if (media) {
    draft.mediaData.push(media);
    const approxSizeKb = Math.round((media.data.length * 3 / 4) / 1024);
    addLog('bot', `Gambar ${mediaIndex} berhasil diunduh (sekitar ${approxSizeKb} KB).`);
  } else {
    addLog('error', `Gagal mengunduh gambar ${mediaIndex} setelah beberapa percobaan.`);
  }
}

function removePendingOwnMediaUpload(entry) {
  if (!entry || !entry.keys) return;
  for (const key of entry.keys) {
    pendingOwnMediaUploads.delete(key);
  }
}

function waitForOwnMediaUpload(msg, draft, mediaIndex) {
  const keys = getMessageKeyCandidates(msg);
  let finished = false;

  const task = new Promise(resolve => {
    const finish = async (uploadedMsg) => {
      if (finished) return;
      finished = true;
      clearTimeout(timeout);
      removePendingOwnMediaUpload(entry);

      try {
        await downloadAndStoreDraftMedia(uploadedMsg || msg, draft, mediaIndex);
      } catch (err) {
        addLog('error', `Gagal mengunduh gambar ${mediaIndex} setelah upload WA: ${err.message}`);
      } finally {
        resolve();
      }
    };

    const timeout = setTimeout(() => {
      addLog('bot', `Media ${mediaIndex} belum mengirim event upload selesai, mencoba download paksa...`);
      finish(msg);
    }, 90000);

    const entry = { keys, finish };
    for (const key of keys) {
      pendingOwnMediaUploads.set(key, entry);
    }
  });

  return task;
}

client.on('media_uploaded', async (msg) => {
  const keys = getMessageKeyCandidates(msg);
  const entry = keys.map(key => pendingOwnMediaUploads.get(key)).find(Boolean);

  if (!entry) return;

  addLog('bot', 'Upload media WhatsApp selesai, mulai download gambar hasil forward...');
  await entry.finish(msg);
});

// Monitored incoming message handler.
// message_create also catches messages forwarded/sent by the logged-in admin account.
client.on('message_create', async (msg) => {
  const config = readConfig();
  if (!config.botActive) return;

  try {
    const groupContext = await getGroupContextFromMessage(msg);
    if (!groupContext) return;

    const monitoredGroups = Array.isArray(config.monitoredGroups) ? config.monitoredGroups : [];
    const matchedGroup = monitoredGroups.find(g => {
      const target = (g || '').trim().toLowerCase();
      const current = (groupContext.chatName || '').trim().toLowerCase();
      if (!target) return false;
      if (current) return current === target || current.includes(target);
      return true;
    });

    if (!matchedGroup) {
      if (groupContext.chatName) {
        addLog('whatsapp', `Pesan masuk di grup "${groupContext.chatName}", tapi grup ini belum didaftarkan di dashboard.`);
      }
      return;
    }

    const effectiveGroupName = groupContext.chatName || matchedGroup;
    const senderKey = msg.author || (msg.fromMe ? 'self-admin' : msg.from || 'unknown');
    const key = `${groupContext.chatIdSerialized}_${senderKey}`;

    if (!pendingDrafts[key]) {
      pendingDrafts[key] = { textMsg: null, mediaData: [], mediaTasks: [] };
    }

    const draft = pendingDrafts[key];

    if (isLikelyMediaMessage(msg)) {
      const mediaIndex = draft.mediaTasks.length + 1;
      let mediaTask;

      if (msg.fromMe) {
        addLog('bot', `Media forward dari admin terdeteksi di grup "${effectiveGroupName}". Menunggu upload WhatsApp selesai...`);
        mediaTask = waitForOwnMediaUpload(msg, draft, mediaIndex);
      } else {
        addLog('bot', `Media terdeteksi dari grup "${effectiveGroupName}". Download langsung dimulai...`);
        mediaTask = downloadAndStoreDraftMedia(msg, draft, mediaIndex)
          .catch(err => {
            addLog('error', `Gagal mengunduh gambar ${mediaIndex}: ${err.message}`);
          });
      }

      draft.mediaTasks.push(mediaTask);
    }

    if (msg.body && msg.body.trim().length > 30) {
      // Store the longest text as the press release body. This also supports images with long captions.
      if (!draft.textMsg || msg.body.length > draft.textMsg.body.length) {
        draft.textMsg = msg;
      }
    }

    // Reset timer (debounce after the latest media/text part).
    if (draft.timer) {
      clearTimeout(draft.timer);
    }

    draft.timer = setTimeout(async () => {
      try {
        const finalDraft = pendingDrafts[key];
        delete pendingDrafts[key];
        if (!finalDraft) return;

        if (finalDraft.mediaTasks && finalDraft.mediaTasks.length > 0) {
          addLog('bot', `Menunggu ${finalDraft.mediaTasks.length} proses download media selesai sebelum posting...`);
          await Promise.allSettled(finalDraft.mediaTasks);
        }

        if (finalDraft.textMsg) {
          const expectedMediaCount = finalDraft.mediaTasks ? finalDraft.mediaTasks.length : 0;
          await handleGroupedPosting(finalDraft.textMsg, finalDraft.mediaData, effectiveGroupName, expectedMediaCount);
        } else {
          addLog('bot', `Pesan gambar di grup "${effectiveGroupName}" diabaikan karena tidak disertai teks rilis berita.`);
        }
      } catch (err) {
        addLog('error', `Gagal memproses draft pesan grup "${effectiveGroupName}": ${err.message}`);
      }
    }, GROUPING_WAIT_MS);

    addLog('whatsapp', `Menerima bagian pesan dari ${msg.fromMe ? 'ADMIN SENDIRI' : senderKey} di "${effectiveGroupName}"`);
  } catch (err) {
    console.error('Error handling message_create:', err);
    addLog('error', `Error handling message_create: ${err.message}`);
  }
});

// Launch server & client
app.listen(PORT, () => {
  addLog('server', `Aplikasi Angin Surga Web V2 berjalan di http://localhost:${PORT}`);
  client.initialize().catch(err => {
    addLog('error', `Gagal inisialisasi WA Client: ${err.message}`);
  });
});
