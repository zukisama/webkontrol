const express = require('express');
const { Client, LocalAuth } = require('whatsapp-web.js');
const qrcode = require('qrcode');
const axios = require('axios');
const fs = require('fs');
const path = require('path');

const app = express();
const PORT = 8181;

app.use(express.json());

// Dashboard helper: inject tombol Logout/Restart tanpa perlu edit public/index.html
app.get(['/', '/index.html'], (req, res, next) => {
  const indexPath = path.join(__dirname, 'public', 'index.html');
  if (!fs.existsSync(indexPath)) return next();
  try {
    let html = fs.readFileSync(indexPath, 'utf8');
    const inject = `
<style>
  #asv3-wa-panel{position:fixed;right:18px;bottom:18px;z-index:99999;background:#111827;color:#fff;border-radius:14px;padding:12px;box-shadow:0 10px 30px rgba(0,0,0,.25);font-family:Arial,sans-serif;min-width:210px}
  #asv3-wa-panel .title{font-size:12px;opacity:.75;margin-bottom:8px}
  #asv3-wa-panel button{border:0;border-radius:9px;padding:8px 10px;margin:3px;cursor:pointer;font-weight:700;font-size:12px}
  #asv3-wa-logout{background:#dc2626;color:#fff}
  #asv3-wa-restart{background:#2563eb;color:#fff}
  #asv3-wa-refresh{background:#16a34a;color:#fff}
  #asv3-wa-info{font-size:11px;opacity:.85;margin-top:6px;line-height:1.35;word-break:break-word}
</style>
<div id="asv3-wa-panel">
  <div class="title">WhatsApp Bot Control</div>
  <button id="asv3-wa-logout">Logout WA</button>
  <button id="asv3-wa-restart">Restart</button>
  <button id="asv3-wa-refresh">Refresh</button>
  <div id="asv3-wa-info">Loading status...</div>
</div>
<script>
(function(){
  async function getStatus(){
    try{
      const r = await fetch('/api/status');
      const j = await r.json();
      document.getElementById('asv3-wa-info').innerHTML = 'Status: <b>'+ (j.status || '-') +'</b><br>User: '+ (j.user || '-') +'<br>Post hari ini: '+ (j.successPostCounterToday || 0);
    }catch(e){ document.getElementById('asv3-wa-info').textContent='Gagal ambil status'; }
  }
  async function postAction(url, msg){
    if(!confirm(msg)) return;
    const btns = document.querySelectorAll('#asv3-wa-panel button');
    btns.forEach(b=>b.disabled=true);
    try{
      const r = await fetch(url,{method:'POST'});
      const j = await r.json();
      alert(j.message || 'OK');
      setTimeout(getStatus, 1200);
    }catch(e){ alert('Gagal: '+e.message); }
    btns.forEach(b=>b.disabled=false);
  }
  document.getElementById('asv3-wa-logout').onclick=function(){postAction('/api/logout','Logout WhatsApp dan hapus session? QR baru akan muncul.');};
  document.getElementById('asv3-wa-restart').onclick=function(){postAction('/api/restart','Restart koneksi WhatsApp bot?');};
  document.getElementById('asv3-wa-refresh').onclick=getStatus;
  getStatus(); setInterval(getStatus, 5000);
})();
</script>`;
    if (html.includes('</body>')) html = html.replace('</body>', inject + '\n</body>');
    else html += inject;
    res.type('html').send(html);
  } catch (err) {
    next();
  }
});

app.use(express.static(path.join(__dirname, 'public')));

// Global state variables
let waStatus = 'disconnected'; // disconnected, qr, connecting, ready
let qrCodeBase64 = null;
let loggedInUser = null;
const transactionLogs = [];
let client = null;
let initializingClient = false;
// Helper to format local timezone date string (YYYY-MM-DD) without UTC shift
function formatDateLocal(dateObj) {
  if (!dateObj || !(dateObj instanceof Date) || isNaN(dateObj)) {
    dateObj = new Date();
  }
  const y = dateObj.getFullYear();
  const m = String(dateObj.getMonth() + 1).padStart(2, '0');
  const d = String(dateObj.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

let lastReadyAt = null;
let successPostCounterToday = 0;
let counterDate = formatDateLocal(new Date());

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
  const today = formatDateLocal(new Date());
  if (today !== counterDate) {
    counterDate = today;
    successPostCounterToday = 0;
  }

  res.json({
    status: waStatus,
    qr: qrCodeBase64,
    user: loggedInUser,
    lastReadyAt,
    successPostCounterToday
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

app.post('/api/logs/clear', (req, res) => {
  transactionLogs.length = 0;
  addLog('server', 'Log dashboard dibersihkan.');
  res.json({ success: true, message: 'Log berhasil dibersihkan.' });
});

app.post('/api/logout', async (req, res) => {
  try {
    addLog('whatsapp', 'Logout WhatsApp diminta dari dashboard...');

    if (client) {
      try { await client.logout(); } catch (err) { addLog('error', `Logout WA error: ${err.message}`); }
      try { await client.destroy(); } catch (err) { addLog('error', `Destroy client error: ${err.message}`); }
      client = null;
    }

    const authPath = path.join(__dirname, '.wwebjs_auth');
    const cachePath = path.join(__dirname, '.wwebjs_cache');

    if (fs.existsSync(authPath)) fs.rmSync(authPath, { recursive: true, force: true });
    if (fs.existsSync(cachePath)) fs.rmSync(cachePath, { recursive: true, force: true });

    waStatus = 'disconnected';
    qrCodeBase64 = null;
    loggedInUser = null;
    lastReadyAt = null;

    setTimeout(() => initializeWhatsAppClient(), 1500);

    res.json({ success: true, message: 'Logout berhasil. QR baru akan muncul sebentar lagi.' });
  } catch (err) {
    addLog('error', `API logout gagal: ${err.message}`);
    res.status(500).json({ success: false, message: err.message });
  }
});

app.post('/api/restart', async (req, res) => {
  try {
    addLog('whatsapp', 'Restart WhatsApp client diminta dari dashboard...');

    if (client) {
      try { await client.destroy(); } catch (err) { addLog('error', `Destroy client error: ${err.message}`); }
      client = null;
    }

    waStatus = 'connecting';
    qrCodeBase64 = null;
    loggedInUser = null;

    setTimeout(() => initializeWhatsAppClient(), 1500);

    res.json({ success: true, message: 'Restart client berhasil diproses.' });
  } catch (err) {
    addLog('error', `API restart gagal: ${err.message}`);
    res.status(500).json({ success: false, message: err.message });
  }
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
  const dateRegex = /(?:[A-Za-zÀ-ÿ\s]+,\s*)?(\d{1,2})\s+(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+(\d{4})/i;
  const match = bodyText ? bodyText.match(dateRegex) : null;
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
  if (!messageText) return { title: 'Press Release Auto-Post', contentBody: '' };

  // 1. Cut off Narahubung / Sekilas Tentang / Footer
  let cleanText = messageText;
  const cutIndex = cleanText.search(/(?:Narahubung|Narahubung:|Sekilas Tentang|Serta Dukung Program|Contact Person:)/i);
  if (cutIndex !== -1) {
    cleanText = cleanText.substring(0, cutIndex).trim();
  }

  let title = '';
  let contentBody = '';

  // 2. Cari judul tercetak tebal (*Judul*) yang ada di dalam teks
  const boldMatch = cleanText.match(/\*([^*]{10,300})\*/);
  if (boldMatch) {
    title = boldMatch[1].trim().replace(/\.+$/, '').trim();
    const titleEndIdx = cleanText.indexOf(boldMatch[0]) + boldMatch[0].length;
    contentBody = cleanText.substring(titleEndIdx).trim();
  } else {
    // 3. Fallback jika tidak ada format *teks tebal*: pisahkan per baris & filter nomor dokumen/header
    const lines = cleanText.split('\n').map(l => l.trim()).filter(Boolean);
    const filteredLines = lines.filter(line =>
      !/^(?:draft\s+)?(?:siaran\s+pers|press\s+release|info\s+pers)\b/i.test(line) &&
      !/^(?:no\.?|nomor)\b.*\/\d{4}/i.test(line) &&
      !/\b\d+[\w.-]*\/[A-Za-z\d._/-]+\/\d{4}\b/.test(line) &&
      !/^PLN\s+UID\b/i.test(line)
    );

    if (filteredLines.length > 0) {
      title = filteredLines[0].replace(/\*+/g, '').replace(/\.+$/, '').trim();
      contentBody = filteredLines.slice(1).join('\n').trim();
    } else if (lines.length > 0) {
      title = lines[0].replace(/\*+/g, '').replace(/\.+$/, '').trim();
      contentBody = lines.slice(1).join('\n').trim();
    } else {
      title = 'Press Release Auto-Post';
      contentBody = cleanText;
    }
  }

  if (!title || title.length < 5) {
    title = 'Press Release Auto-Post';
  }

  return { title, contentBody };
}

// Extract tags from title
function ekstrakTagDariJudul(title) {
  // Tag paten jangan kebanyakan sesuai request
  const fixedTags = ['PLN', 'PLN UID Jakarta Raya'];
  if (!title) return fixedTags;

  const stopwords = new Set([
    'dalam', 'untuk', 'dengan', 'adalah', 'bahwa', 'yaitu', 'yakni',
    'antara', 'tentang', 'seperti', 'melalui', 'secara', 'terhadap',
    'karena', 'sehingga', 'melakukan', 'tersebut', 'kembali', 'menjadi',
    'kepada', 'berada', 'selama', 'yang', 'dan', 'atau', 'pada', 'dari',
    'ini', 'itu', 'atas', 'raih', 'dapat', 'jadi', 'akan', 'telah', 'untuknya',
    'terbaik', 'award', 'tahun'
  ]);

  const cleanTitle = title.replace(/[^a-zA-Z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim();
  const words = cleanTitle.split(' ').filter(Boolean);
  const dynamicTags = [];

  // Frasa penting 2 kata dulu, maksimal 4 tag dinamis agar tidak kebanyakan.
  for (let i = 0; i < words.length - 1 && dynamicTags.length < 4; i++) {
    const a = words[i];
    const b = words[i + 1];
    if (
      a.length > 3 && b.length > 3 &&
      !stopwords.has(a.toLowerCase()) &&
      !stopwords.has(b.toLowerCase())
    ) {
      dynamicTags.push(`${a} ${b}`);
    }
  }

  // Kalau frasa masih sedikit, tambahkan keyword satuan maksimal total 6 tag dinamis.
  for (const word of words) {
    if (dynamicTags.length >= 6) break;
    const lower = word.toLowerCase();
    if (word.length > 3 && !stopwords.has(lower)) dynamicTags.push(word);
  }

  return Array.from(new Set([...fixedTags, ...dynamicTags]));
}


// Helper to format the first paragraph to bold the date header (e.g. Jakarta, 29 Juni 2026 – )
function formatFirstParagraph(paragraphText) {
  if (!paragraphText) return paragraphText;

  const text = String(paragraphText).trim();

  // Format yang didukung:
  // JAKARTA (06/07) – isi berita
  // Jakarta (06/07/2026) - isi berita
  // Jakarta, 06/07 – isi berita
  // Jakarta, 06/07/2026 – isi berita
  // Jakarta, 6 Juli 2026 – isi berita
  const patterns = [
    /^([A-Za-zÀ-ÿ .'-]+\s*\(\s*\d{1,2}\/\d{1,2}(?:\/\d{2,4})?\s*\))\s*([-–—:]?)\s*(.*)$/i,
    /^([A-Za-zÀ-ÿ .'-]+,\s*\d{1,2}\/\d{1,2}(?:\/\d{2,4})?)\s*([-–—:]?)\s*(.*)$/i,
    /^([A-Za-zÀ-ÿ .'-]+,\s*\d{1,2}\s+(?:Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+\d{4})\s*([-–—:]?)\s*(.*)$/i
  ];

  for (const pattern of patterns) {
    const match = text.match(pattern);
    if (match) {
      const header = match[1].trim();
      const separator = match[2] ? ` ${match[2]}` : '';
      const rest = match[3] ? ` ${match[3].trim()}` : '';
      return `<strong>${header}</strong>${separator}${rest}`;
    }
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

// =============================================
// Retry helper: retries an async function up to maxRetries times with exponential backoff
// Also retries when result is null/undefined (since XML-RPC functions return null on failure)
// =============================================
async function retryAsync(fn, description, maxRetries = 3, baseDelayMs = 3000) {
  for (let attempt = 1; attempt <= maxRetries; attempt++) {
    try {
      const result = await fn();
      if (result !== null && result !== undefined) {
        if (attempt > 1) {
          addLog('bot', `✅ Berhasil pada percobaan ke-${attempt}: ${description}`);
        }
        return result;
      }
      // Result is null/undefined — treat as failure
      addLog('error', `[Attempt ${attempt}/${maxRetries}] ${description}: Hasil null/gagal`);
    } catch (err) {
      addLog('error', `[Attempt ${attempt}/${maxRetries}] ${description}: ${err.message}`);
    }
    
    if (attempt < maxRetries) {
      const delay = baseDelayMs * attempt; // exponential-ish backoff
      addLog('bot', `⏳ Menunggu ${delay / 1000} detik sebelum retry ke-${attempt + 1}...`);
      await new Promise(r => setTimeout(r, delay));
    } else {
      addLog('error', `❌ Gagal setelah ${maxRetries} percobaan: ${description}`);
    }
  }
  return null;
}

// =============================================
// Check if a post with the same slug already exists on a WordPress site
// =============================================
async function checkPostExistsXmlRpc(url, username, password, slug) {
  const xmlPayload = `<?xml version="1.0"?>
  <methodCall>
    <methodName>wp.getPosts</methodName>
    <params>
      <param><value><int>1</int></value></param>
      <param><value><string>${xmlEscape(username)}</string></value></param>
      <param><value><string>${xmlEscape(password)}</string></value></param>
      <param><value>
        <struct>
          <member><name>post_type</name><value><string>post</string></value></member>
          <member><name>post_status</name><value><string>publish</string></value></member>
          <member><name>number</name><value><int>5</int></value></member>
          <member><name>s</name><value><string>${xmlEscape(slug.replace(/-/g, ' '))}</string></value></member>
        </struct>
      </value></param>
      <param><value>
        <array><data>
          <value><string>post_name</string></value>
          <value><string>post_title</string></value>
          <value><string>link</string></value>
        </data></array>
      </value></param>
    </params>
  </methodCall>`;

  try {
    const response = await axios.post(url, xmlPayload, {
      headers: { 'Content-Type': 'text/xml' },
      timeout: 15000
    });

    // Check if any returned post_name matches (or starts with) our slug
    const slugMatches = response.data.match(/<name>post_name<\/name><value><string>(.*?)<\/string><\/value>/g) || [];
    for (const match of slugMatches) {
      const extractedSlug = match.replace(/<name>post_name<\/name><value><string>/, '').replace(/<\/string><\/value>/, '');
      // Exact match or WP appended -2, -3 etc
      if (extractedSlug === slug || extractedSlug.startsWith(slug + '-')) {
        addLog('bot', `Post dengan slug "${slug}" sudah ada di ${url} (ditemukan: "${extractedSlug}"). Skip.`);
        return extractedSlug;
      }
    }
  } catch (err) {
    // If we can't check, log but don't block — proceed to post
    addLog('error', `Gagal cek duplikat di ${url}: ${err.message}`);
  }
  return null; // not found, safe to post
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

function xmlEscape(value) {
  return String(value || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&apos;');
}

// Simpan caption attachment WordPress, terutama untuk featured image/thumbnail.
async function setMediaCaptionXmlRpc(url, username, password, mediaId, caption) {
  if (!mediaId || !caption) return false;
  const cleanCaption = String(caption).replace(/\*/g, '').trim();
  if (!cleanCaption) return false;

  const xmlPayload = `<?xml version="1.0"?>
  <methodCall>
    <methodName>wp.editPost</methodName>
    <params>
      <param><value><int>1</int></value></param>
      <param><value><string>${xmlEscape(username)}</string></value></param>
      <param><value><string>${xmlEscape(password)}</string></value></param>
      <param><value><int>${parseInt(mediaId, 10)}</int></value></param>
      <param><value>
        <struct>
          <member><name>post_excerpt</name><value><string>${xmlEscape(cleanCaption)}</string></value></member>
          <member><name>post_content</name><value><string>${xmlEscape(cleanCaption)}</string></value></member>
        </struct>
      </value></param>
    </params>
  </methodCall>`;

  try {
    await axios.post(url, xmlPayload, { headers: { 'Content-Type': 'text/xml' } });
    return true;
  } catch (err) {
    addLog('error', `Gagal menyimpan caption media ${mediaId} di ${url}: ${err.message}`);
    return false;
  }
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
    return res.status === 200 ? true : null;
  } catch (err) {
    addLog('error', `Google Sheet submission failed for ${link}: ${err.message}`);
    return null;
  }
}

// In-memory set to track links already submitted to Google Sheet (prevents duplicate submissions)
const submittedGoogleSheetLinks = new Set();

// Background handler for auto-processing WhatsApp message
// Background handler for auto-processing grouped WhatsApp messages
// mediaData = array of { data, mimetype, filename, caption } already downloaded
async function handleGroupedPosting(textMsg, mediaData, groupName) {
  const config = readConfig();
  addLog('bot', `Mulai memproses pesan rilis dari grup "${groupName}"...`);
  
  const parsed = parsePressRelease(textMsg.body);
  const parsedDate = parseIndoDate(textMsg.body);
  const slug = buatSlug(parsed.title);
  
  addLog('bot', `Judul Rilis hasil ekstrak: "${parsed.title}"`);
  addLog('bot', `Tanggal Rilis hasil ekstrak: ${parsedDate.toDateString()}`);

  // mediaData sudah berisi gambar yang ter-download langsung saat pesan masuk
  const uploadedMedia = mediaData || [];

  const activeWebsites = config.websites.filter(w => w.active);
  if (activeWebsites.length === 0) {
    addLog('bot', 'Tidak ada website WordPress aktif yang terkonfigurasi untuk auto-posting.');
    return;
  }

  const successLinks = [];
  const skippedSites = [];

  // Loop through websites to upload media and post content
  for (const site of activeWebsites) {
    try {
      // ========== CEK DUPLIKAT: Skip jika post dengan slug serupa sudah ada ==========
      addLog('bot', `Mengecek duplikat post di ${site.url}...`);
      const existingSlug = await checkPostExistsXmlRpc(site.url, site.username, site.password, slug);
      if (existingSlug) {
        const baseUrl = site.url.replace('/xmlrpc.php', '');
        const existingLink = pilihFormatLink(baseUrl, existingSlug, parsedDate, site.linkFormat);
        addLog('bot', `⏭️ SKIP ${site.url} — post sudah ada: ${existingLink}`);
        skippedSites.push({ url: site.url, existingLink });
        continue; // Skip ke website berikutnya
      }

      const siteUploadedFiles = [];
      
      // Upload media to this site if available (WITH RETRY)
      for (let j = 0; j < uploadedMedia.length; j++) {
        const file = uploadedMedia[j];
        addLog('bot', `Mengupload gambar ${j + 1} ke ${site.url}...`);
        
        const resMedia = await retryAsync(
          () => uploadMediaXmlRpc(
            site.url, site.username, site.password,
            file.filename, file.mimetype, file.data
          ),
          `Upload gambar ${j + 1} ke ${site.url}`
        );
        
        if (resMedia) {
          // Simpan caption WA ke attachment WordPress agar thumbnail/featured image punya caption (WITH RETRY).
          if (file.caption) {
            await retryAsync(
              () => setMediaCaptionXmlRpc(site.url, site.username, site.password, resMedia.id, file.caption),
              `Set caption media ${resMedia.id} di ${site.url}`
            );
          }

          siteUploadedFiles.push({
            id: resMedia.id,
            url: resMedia.url,
            caption: file.caption
          });
          addLog('bot', `Gambar ${j + 1} berhasil diupload ke ${site.url} (Media ID: ${resMedia.id})`);
        } else {
          addLog('error', `Gambar ${j + 1} gagal diupload ke ${site.url} setelah retry. Lanjut ke gambar berikutnya.`);
        }
      }

      // Gambar pertama menjadi featured image / thumbnail WordPress.
      // Gambar pertama TIDAK dimasukkan lagi ke isi artikel supaya tidak dobel.
      const thumbnailId = siteUploadedFiles.length > 0 ? siteUploadedFiles[0].id : 0;
      const thumbnailCaption = siteUploadedFiles.length > 0 ? (siteUploadedFiles[0].caption || '') : '';
      
      // Caption thumbnail ditaruh sebagai elemen pertama di content.
      // Banyak tema WP tidak otomatis menampilkan caption featured image, jadi ini memastikan caption tampil tepat di bawah thumbnail.
      const thumbnailCaptionHtml = thumbnailCaption
        ? `<div style="text-align:center; font-size:11px; font-style:italic; color:#666; margin:6px 0 14px 0; line-height:1.35;">${formatWaFormatting(thumbnailCaption)}</div>`
        : '';

      // Isi artikel hanya menampilkan gambar ke-2, lengkap dengan caption WA.
      let embedHtml = '';
      const selectedImages = siteUploadedFiles.slice(1, 2); // hanya gambar kedua untuk isi berita
      if (selectedImages.length > 0) {
        embedHtml = selectedImages.map((file, idx) => {
          const captionText = file.caption ? formatWaFormatting(file.caption) : '';
          return `<div style="text-align: center; margin: 20px 0;">
            <img src="${file.url}" style="max-width: 100%; height: auto; border-radius: 6px;" alt="Image ${idx + 2}"><br>
            ${captionText ? `<span style="font-size: 11px; font-style: italic; color: #666; display: block; margin-top: 5px; line-height:1.35;">${captionText}</span>` : ''}
          </div>`;
        }).join('\n');
      }

      const finalContentHtml = thumbnailCaptionHtml + convertParagraphsToHtml(parsed.contentBody, embedHtml);

      // Create post on this site (WITH RETRY)
      addLog('bot', `Membuat posting rilis berita di ${site.url}...`);
      const dynamicTags = ekstrakTagDariJudul(parsed.title);
      const postId = await retryAsync(
        () => createPostXmlRpc(
          site.url, site.username, site.password,
          parsed.title, finalContentHtml, slug,
          'News', dynamicTags, thumbnailId, parsedDate
        ),
        `Membuat post di ${site.url}`
      );
      
      if (postId) {
        addLog('bot', `Mengambil link rilis final dari situs ${site.url}...`);
        const realLink = await retryAsync(
          () => getPostLinkXmlRpc(site.url, site.username, site.password, postId, parsedDate, slug, site.linkFormat),
          `Mengambil link post dari ${site.url}`
        );
        if (realLink) {
          successLinks.push(realLink);
          addLog('success', `Rilis sukses diposting: ${realLink}`);
        }
      } else {
        addLog('error', `Gagal membuat posting di ${site.url} setelah semua percobaan retry.`);
      }
    } catch (siteErr) {
      addLog('error', `Gagal memproses situs ${site.url}: ${siteErr.message}`);
    }
  }

  if (skippedSites.length > 0) {
    addLog('bot', `${skippedSites.length} website di-skip karena post sudah ada sebelumnya.`);
  }

  if (successLinks.length === 0 && skippedSites.length === 0) {
    addLog('bot', 'Tidak ada rilis berita yang sukses terposting ke WordPress.');
    return;
  }

  // Gabungkan successLinks + existing links dari skipped sites (untuk notifikasi)
  const allLinks = [...successLinks];
  for (const skipped of skippedSites) {
    allLinks.push(skipped.existingLink);
  }

  // Auto-submit links to Google Sheets (WITH DUPLICATE CHECK & RETRY)
  addLog('bot', `Mengirim ${successLinks.length} link baru ke Google Sheet...`);
  const dateStr = formatDateLocal(parsedDate); // YYYY-MM-DD (WIB local date)
  let gformSuccessCount = 0;
  let gformSkippedCount = 0;

  for (const link of successLinks) {
    // Cek apakah link sudah pernah dikirim ke Google Sheet
    if (submittedGoogleSheetLinks.has(link)) {
      addLog('bot', `⏭️ SKIP Google Sheet — link sudah pernah dikirim: ${link}`);
      gformSkippedCount++;
      continue;
    }

    const gformOk = await retryAsync(
      () => submitToGoogleForm(config.defaultAuthor, dateStr, parsed.title, link),
      `Submit ke Google Sheet: ${link}`
    );
    if (gformOk) {
      gformSuccessCount++;
      submittedGoogleSheetLinks.add(link); // Track link yang sudah dikirim
    }
    // Delay 300ms
    await new Promise(r => setTimeout(r, 300));
  }

  const todayCounterDate = formatDateLocal(new Date());
  if (todayCounterDate !== counterDate) {
    counterDate = todayCounterDate;
    successPostCounterToday = 0;
  }
  successPostCounterToday += successLinks.length;

  addLog('success', `Proses rilis selesai. ${successLinks.length} posting baru terbit, ${skippedSites.length} di-skip (sudah ada), ${gformSuccessCount} link terkirim ke Google Sheets${gformSkippedCount > 0 ? `, ${gformSkippedCount} link Google Sheet di-skip (duplikat)` : ''}.`);

  // Send WhatsApp success notification if a number is registered
  const notifyNum = config.notificationNumber ? config.notificationNumber.trim() : '';
  if (notifyNum && waStatus === 'ready') {
    let cleanedNum = notifyNum.replace(/\D/g, '');
    if (cleanedNum.startsWith('0')) {
      cleanedNum = '62' + cleanedNum.substring(1);
    }
    const chatId = cleanedNum + '@c.us';
    
    let waMsg = `*INFO BOT ANGIN SURGA V2*\n\n`;
    waMsg += `Rilis berita berhasil diproses!\n\n`;
    waMsg += `*Judul:* ${parsed.title}\n`;
    waMsg += `*Tanggal:* ${parsedDate.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}\n\n`;
    
    if (successLinks.length > 0) {
      waMsg += `*Link Posting Baru (${successLinks.length}):*\n`;
      successLinks.forEach((link, idx) => {
        waMsg += `${idx + 1}. ${link}\n`;
      });
    }
    
    if (skippedSites.length > 0) {
      waMsg += `\n*Di-skip (sudah ada - ${skippedSites.length}):*\n`;
      skippedSites.forEach((s, idx) => {
        waMsg += `${idx + 1}. ${s.existingLink}\n`;
      });
    }
    
    waMsg += `\nTotal: ${successLinks.length} posting baru, ${skippedSites.length} di-skip, ${gformSuccessCount} link terkirim ke Google Sheets.`;
    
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
  args: [
    '--no-sandbox',
    '--disable-setuid-sandbox',
    '--disable-dev-shm-usage',
    '--disable-accelerated-2d-canvas',
    '--no-first-run',
    '--disable-gpu',
    '--disable-session-crashed-bubble'
  ]
};

if (chromePath) {
  puppeteerOptions.executablePath = chromePath;
  console.log(`[INFO] Menggunakan executable Chrome lokal: ${chromePath}`);
} else {
  console.log('[INFO] Executable Chrome lokal tidak ditemukan. Menggunakan bawaan Puppeteer.');
}

// Initialise WhatsApp Web Client
function attachWhatsAppEvents(activeClient) {
  activeClient.on('qr', (qr) => {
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

  activeClient.on('connecting', () => {
    waStatus = 'connecting';
    qrCodeBase64 = null;
    addLog('whatsapp', 'Menghubungkan ke WhatsApp Web...');
  });

  activeClient.on('ready', async () => {
    waStatus = 'ready';
    qrCodeBase64 = null;

    // Di beberapa versi whatsapp-web.js, activeClient.info bisa belum siap saat event ready.
    // Dibuat aman supaya server tidak crash karena pushname/wid undefined.
    const info = activeClient.info || {};
    const wid = info.wid || {};
    loggedInUser = info.pushname || wid.user || 'WhatsApp Connected';
    const waNumber = wid.user || '-';

    lastReadyAt = new Date().toISOString();
    addLog('whatsapp', `WhatsApp siap! Terhubung sebagai: ${loggedInUser} (${waNumber})`);
  });

  activeClient.on('auth_failure', (message) => {
    waStatus = 'disconnected';
    qrCodeBase64 = null;
    loggedInUser = null;
    addLog('error', `Autentikasi WhatsApp gagal: ${message}`);
  });

  activeClient.on('disconnected', async (reason) => {
    waStatus = 'disconnected';
    qrCodeBase64 = null;
    loggedInUser = null;
    addLog('whatsapp', `WhatsApp terputus: ${reason}`);

    if (activeClient) {
      try {
        await activeClient.destroy();
      } catch (err) {
        // Safe destroy ignore
      }
    }
    if (client === activeClient) {
      client = null;
    }

    // Auto reconnect ringan. Jika session masih valid, akan ready lagi.
    setTimeout(() => initializeWhatsAppClient(), 5000);
  });

  // Pending message drafts queue for grouping media and text
  const pendingDrafts = {};

  // Pakai message_create supaya pesan dari admin sendiri juga kebaca.
  activeClient.on('message_create', async (msg) => {
    const config = readConfig();
    if (!config.botActive) return;

    // Deteksi JID grup yang berakhiran @g.us
    const remoteJid = (msg.id && msg.id.remote) || '';
    const fromJid = msg.from || '';
    const toJid = msg.to || '';
    const groupJid = [remoteJid, fromJid, toJid].find(j => j && typeof j === 'string' && j.endsWith('@g.us'));

    if (!groupJid) return; // Abaikan pesan pribadi & status broadcast

    try {
      let chatName = '';
      let chatIdSerialized = groupJid;

      // Ambil nama grup secara aman dari WA Web atau data mentah pesan
      try {
        const chat = await msg.getChat();
        if (chat && chat.name) {
          chatName = chat.name.trim();
          chatIdSerialized = (chat.id && chat.id._serialized) || groupJid;
        }
      } catch (e1) {
        try {
          const chat = await activeClient.getChatById(groupJid);
          if (chat && chat.name) {
            chatName = chat.name.trim();
            chatIdSerialized = (chat.id && chat.id._serialized) || groupJid;
          }
        } catch (e2) {
          // Jika getChat melempar error 'r', ambil dari data mentah pesan
          if (msg._data) {
            chatName = (msg._data.chatName || msg._data.formattedTitle || msg._data.name || '').trim();
          }
        }
      }

      // Cocokkan nama grup dengan daftar monitoredGroups
      const matchedConfigGroup = config.monitoredGroups.find(g => {
        const target = g.trim().toLowerCase();
        const current = chatName.toLowerCase();
        if (current) return current === target || current.includes(target);
        // Jika nama grup tidak bisa dibaca dari memory WA Web, izinkan pesan masuk untuk diproses jika ada monitored group
        return true;
      });

      if (!matchedConfigGroup && chatName) {
        addLog('whatsapp', `ℹ️ Pesan masuk di grup "${chatName}", tapi grup ini belum didaftarkan di Monitored Groups dashboard.`);
        return;
      }

      const effectiveGroupTitle = chatName || matchedConfigGroup || 'Grup WhatsApp';
      const senderKey = msg.author || msg.from || (msg.fromMe ? 'self-admin' : 'unknown');
      const key = `${chatIdSerialized}_${senderKey}`;

      if (!pendingDrafts[key]) {
        pendingDrafts[key] = { textMsg: null, mediaData: [] };
      }

      // Unduh media SEGERA saat pesan masuk (jangan ditunda sampai grouping selesai,
      // karena referensi internal media pada pesan forwarded akan basi/stale setelah beberapa detik)
      const isMediaMsg = msg.hasMedia || msg.type === 'image' || msg.type === 'video' || msg.type === 'document' || (msg._data && msg._data.isMedia);
      if (isMediaMsg) {
        addLog('bot', `🔍 Media terdeteksi: type=${msg.type}, hasMedia=${msg.hasMedia}, isForwarded=${msg.isForwarded || msg._data?.isForwarded || false}`);
        
        try {
          // Tunggu 2 detik dulu agar WA Web sempat cache media ke browser memory
          await new Promise(r => setTimeout(r, 2000));
          
          let media = null;
          for (let attempt = 1; attempt <= 5; attempt++) {
            try {
              addLog('bot', `⏳ Download media percobaan ke-${attempt}...`);
              media = await msg.downloadMedia();
              
              if (media) {
                const dataLen = media.data ? media.data.length : 0;
                addLog('bot', `📊 Hasil download: mimetype=${media.mimetype}, dataLength=${dataLen}`);
                if (dataLen > 50) {
                  addLog('bot', `✅ Media valid ditemukan pada percobaan ke-${attempt}`);
                  break;
                }
                addLog('bot', `⚠️ Data media terlalu kecil (${dataLen} bytes), mencoba lagi...`);
              } else {
                addLog('bot', `⚠️ downloadMedia() mengembalikan null/undefined, mencoba lagi...`);
              }
            } catch (dlErr) {
              addLog('bot', `⚠️ Download error percobaan ke-${attempt}: ${dlErr.message}`);
            }
            // Jeda 3 detik antar percobaan
            if (attempt < 5) await new Promise(r => setTimeout(r, 3000));
          }
          
          if (media && media.data && media.data.length > 50) {
            pendingDrafts[key].mediaData.push({
              data: media.data,
              mimetype: media.mimetype || 'image/jpeg',
              filename: media.filename || `wa_attachment_${Date.now()}.jpg`,
              caption: msg.body || ''
            });
            addLog('bot', `📷 Gambar berhasil diunduh (${Math.round(media.data.length / 1024)} KB).`);
          } else {
            addLog('error', `Gagal mengunduh gambar setelah 5 percobaan. Cek log di atas untuk detail.`);
          }
        } catch (err) {
          addLog('error', `Gagal mengunduh media (outer): ${err.message}`);
        }
      }

      // Baik pesan teks biasa maupun gambar ber-caption yang berisi rilis berita (> 30 karakter)
      if (msg.body && msg.body.trim().length > 30) {
        if (!pendingDrafts[key].textMsg || msg.body.length > pendingDrafts[key].textMsg.body.length) {
          pendingDrafts[key].textMsg = msg;
        }
      }

      if (pendingDrafts[key].timer) {
        clearTimeout(pendingDrafts[key].timer);
      }

      pendingDrafts[key].timer = setTimeout(() => {
        const draft = pendingDrafts[key];
        delete pendingDrafts[key];

        if (draft.textMsg) {
          handleGroupedPosting(draft.textMsg, draft.mediaData, effectiveGroupTitle);
        } else {
          addLog('bot', `Pesan di grup "${effectiveGroupTitle}" diabaikan karena tidak berisi teks rilis berita (> 30 karakter).`);
        }
      }, 5000);

      addLog('whatsapp', `📩 Menerima bagian pesan dari ${msg.fromMe ? 'ADMIN SENDIRI' : senderKey} di grup "${effectiveGroupTitle}" (menunggu 5 detik untuk grouping)...`);
    } catch (err) {
      addLog('error', `Error handling message_create: ${err.message}`);
    }
  });
}

async function initializeWhatsAppClient() {
  if (initializingClient) {
    addLog('whatsapp', 'Inisialisasi WhatsApp masih berjalan, request baru diabaikan.');
    return;
  }

  initializingClient = true;

  if (client) {
    try {
      await client.destroy();
    } catch (err) {
      // Safe destroy ignore
    }
    client = null;
  }

  try {
    client = new Client({
      authStrategy: new LocalAuth(),
      puppeteer: puppeteerOptions
    });

    attachWhatsAppEvents(client);

    client.initialize()
      .catch(err => {
        waStatus = 'disconnected';
        addLog('error', `Gagal inisialisasi WA Client: ${err.message}`);
      })
      .finally(() => {
        initializingClient = false;
      });
  } catch (err) {
    initializingClient = false;
    waStatus = 'disconnected';
    addLog('error', `Gagal membuat WA Client: ${err.message}`);
  }
}

// Launch server & client
app.listen(PORT, () => {
  addLog('server', `Aplikasi Angin Surga Web V3 berjalan di http://localhost:${PORT}`);
  initializeWhatsAppClient();
});

// Process shutdown cleanup
const handleShutdown = async (signal) => {
  addLog('server', `Server dihentikan (${signal}). Membersihkan koneksi WhatsApp...`);
  if (client) {
    try { await client.destroy(); } catch (e) {}
  }
  process.exit(0);
};

process.on('SIGINT', () => handleShutdown('SIGINT'));
process.on('SIGTERM', () => handleShutdown('SIGTERM'));
