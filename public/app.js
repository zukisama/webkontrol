// Global state
let currentTheme = 'dark';
let activeConfig = null;
let lastLogCount = 0;

// DOM Elements
const themeToggle = document.getElementById('themeToggle');
const navItems = document.querySelectorAll('.nav-item');
const tabContents = document.querySelectorAll('.tab-content');

// Initialize Dashboard
document.addEventListener('DOMContentLoaded', () => {
  // Theme check
  const savedTheme = localStorage.getItem('theme') || 'dark';
  setTheme(savedTheme);

  // Tab Navigation Click Event
  navItems.forEach(item => {
    item.addEventListener('click', (e) => {
      e.preventDefault();
      const tabId = item.getAttribute('data-tab');
      switchTab(tabId);
    });
  });

  // Theme Toggle Button Event
  themeToggle.addEventListener('click', () => {
    const nextTheme = currentTheme === 'dark' ? 'light' : 'dark';
    setTheme(nextTheme);
  });

  // Config management
  loadConfig();
  document.getElementById('saveConfigBtn').addEventListener('click', saveConfigData);
  document.getElementById('addGroupBtn').addEventListener('click', addMonitoredGroup);
  document.getElementById('addSiteBtn').addEventListener('click', addWebsite);
  document.getElementById('clearLogsDisplayBtn').addEventListener('click', clearLogsDisplay);

  // Polling loops
  pollStatus();
  pollLogs();
  setInterval(pollStatus, 2000);
  setInterval(pollLogs, 1500);
});

// Set HTML Theme
function setTheme(theme) {
  currentTheme = theme;
  document.documentElement.setAttribute('data-theme', theme);
  localStorage.setItem('theme', theme);
  themeToggle.textContent = theme === 'dark' ? '☀️ Light Mode' : '🌙 Dark Mode';
}

// Switch Sidebar Tabs
function switchTab(tabId) {
  navItems.forEach(item => {
    item.classList.toggle('active', item.getAttribute('data-tab') === tabId);
  });
  tabContents.forEach(content => {
    content.classList.toggle('active', content.id === tabId);
  });
}

// Fetch WhatsApp status and QR Code
async function pollStatus() {
  try {
    const res = await fetch('/api/status');
    const data = await res.json();
    
    updateWaIndicator(data.status, data.user);
    updateQrCodeDisplay(data.status, data.qr, data.user);
  } catch (err) {
    console.error('Error polling status:', err);
  }
}

// Render status details
function updateWaIndicator(status, user) {
  const indicator = document.getElementById('wa-status-indicator');
  const textEl = indicator.querySelector('.status-text');
  
  indicator.className = `status-indicator ${status}`;
  
  if (status === 'ready') {
    textEl.textContent = `Terhubung: ${user || 'Akun WA'}`;
  } else if (status === 'qr') {
    textEl.textContent = 'Menunggu Scan QR Code';
  } else if (status === 'connecting') {
    textEl.textContent = 'Menghubungkan ke WA Web...';
  } else {
    textEl.textContent = 'Terputus';
  }
}

// Render QR code or ready profile
function updateQrCodeDisplay(status, qrBase64, user) {
  const qrContainer = document.getElementById('qr-container');
  const profileCard = document.getElementById('profile-card');
  
  if (status === 'ready') {
    qrContainer.style.display = 'none';
    profileCard.style.display = 'flex';
    document.getElementById('wa-username').textContent = user || 'WhatsApp User';
    document.getElementById('wa-phone').textContent = 'Bot Aktif';
  } else {
    profileCard.style.display = 'none';
    qrContainer.style.display = 'flex';
    
    if (status === 'qr' && qrBase64) {
      qrContainer.innerHTML = `<img src="${qrBase64}" alt="WA Web QR Code">`;
    } else if (status === 'connecting') {
      qrContainer.innerHTML = `
        <div class="qr-loading-spinner"></div>
        <p>Mengambil QR Code baru...</p>
      `;
    } else {
      qrContainer.innerHTML = `
        <div class="qr-loading-spinner"></div>
        <p>Menunggu WhatsApp Web Client...</p>
      `;
    }
  }
}

// Load configurations from server
async function loadConfig() {
  try {
    const res = await fetch('/api/config');
    activeConfig = await res.json();
    
    // Set variables
    document.getElementById('botActiveToggle').checked = activeConfig.botActive;
    document.getElementById('defaultAuthorInput').value = activeConfig.defaultAuthor;
    document.getElementById('notificationNumberInput').value = activeConfig.notificationNumber || '';
    
    // Bind change listener to botActive toggle
    document.getElementById('botActiveToggle').onchange = (e) => {
      activeConfig.botActive = e.target.checked;
      updateConfigOnServer();
    };

    renderMonitoredGroups();
    renderWebsitesTable();
  } catch (err) {
    console.error('Error loading config:', err);
  }
}

// Render Monitored groups list
function renderMonitoredGroups() {
  const groupList = document.getElementById('groupList');
  groupList.innerHTML = '';
  
  if (activeConfig.monitoredGroups.length === 0) {
    groupList.innerHTML = '<li class="group-list-item" style="color: var(--text-secondary);">Belum ada grup yang dipantau.</li>';
    return;
  }
  
  activeConfig.monitoredGroups.forEach((group, idx) => {
    const li = document.createElement('li');
    li.className = 'group-list-item';
    li.innerHTML = `
      <span>${group}</span>
      <button class="btn btn-secondary btn-sm btn-danger-hover" onclick="removeMonitoredGroup(${idx})">Hapus</button>
    `;
    groupList.appendChild(li);
  });
}

// Add monitored group
function addMonitoredGroup() {
  const input = document.getElementById('newGroupInput');
  const value = input.value.trim();
  
  if (!value) return;
  if (activeConfig.monitoredGroups.includes(value)) {
    alert('Grup ini sudah masuk ke dalam daftar pantau!');
    return;
  }
  
  activeConfig.monitoredGroups.push(value);
  input.value = '';
  renderMonitoredGroups();
  updateConfigOnServer();
}

// Remove monitored group
window.removeMonitoredGroup = function(idx) {
  activeConfig.monitoredGroups.splice(idx, 1);
  renderMonitoredGroups();
  updateConfigOnServer();
};

// Render WordPress sites toggle table
function renderWebsitesTable() {
  const tableBody = document.getElementById('websiteTableBody');
  tableBody.innerHTML = '';
  
  activeConfig.websites.forEach((site, idx) => {
    const tr = document.createElement('tr');
    const displayUrl = site.url.replace('/xmlrpc.php', '');
    tr.innerHTML = `
      <td><strong>${displayUrl}</strong></td>
      <td>${site.username}</td>
      <td>
        <select class="form-control form-control-sm" style="width: auto; padding: 2px 5px; font-size: 13px;" onchange="changeWebsiteLinkFormat(${idx}, this.value)">
          <option value="postname" ${site.linkFormat === 'postname' ? 'selected' : ''}>Nama Post (Slug)</option>
          <option value="year_month_day" ${site.linkFormat === 'year_month_day' ? 'selected' : ''}>index.php/Thn/Bln/Tgl/Slug</option>
        </select>
      </td>
      <td>
        <label class="switch">
          <input type="checkbox" ${site.active ? 'checked' : ''} onchange="toggleWebsite(${idx}, this.checked)">
          <span class="slider round"></span>
        </label>
      </td>
      <td>
        <button class="btn btn-secondary btn-sm btn-danger-hover" onclick="removeWebsite(${idx})">Hapus</button>
      </td>
    `;
    tableBody.appendChild(tr);
  });
}

// Add WordPress website target
function addWebsite() {
  const urlInput = document.getElementById('newSiteUrl');
  const userInput = document.getElementById('newSiteUser');
  const passwordInput = document.getElementById('newSitePassword');
  const linkFormatSelect = document.getElementById('newSiteLinkFormat');
  
  let urlVal = urlInput.value.trim();
  const userVal = userInput.value.trim();
  const passwordVal = passwordInput.value.trim();
  const linkFormatVal = linkFormatSelect.value;
  
  if (!urlVal || !userVal || !passwordVal) {
    alert('Harap isi URL, Username, dan Password!');
    return;
  }
  
  // Clean & Format URL to end with /xmlrpc.php
  if (!urlVal.endsWith('/xmlrpc.php')) {
    urlVal = urlVal.replace(/\/$/, '') + '/xmlrpc.php';
  }
  
  // Avoid duplicate URLs
  if (activeConfig.websites.some(w => w.url.toLowerCase() === urlVal.toLowerCase())) {
    alert('Situs WordPress ini sudah terdaftar!');
    return;
  }
  
  activeConfig.websites.push({
    url: urlVal,
    username: userVal,
    password: passwordVal,
    active: true,
    linkFormat: linkFormatVal
  });
  
  // Reset fields
  urlInput.value = '';
  userInput.value = '';
  passwordInput.value = '';
  
  renderWebsitesTable();
  updateConfigOnServer();
}

// Remove WordPress website target
window.removeWebsite = function(idx) {
  if (confirm('Apakah Anda yakin ingin menghapus situs WordPress target ini?')) {
    activeConfig.websites.splice(idx, 1);
    renderWebsitesTable();
    updateConfigOnServer();
  }
};

// Toggle WordPress site state
window.toggleWebsite = function(idx, checked) {
  activeConfig.websites[idx].active = checked;
  updateConfigOnServer();
};

// Change WordPress link format setting
window.changeWebsiteLinkFormat = function(idx, val) {
  activeConfig.websites[idx].linkFormat = val;
  updateConfigOnServer();
};

// Save config default writer
function saveConfigData() {
  const authorSelect = document.getElementById('defaultAuthorInput');
  activeConfig.defaultAuthor = authorSelect.value;
  activeConfig.notificationNumber = document.getElementById('notificationNumberInput').value.trim();
  updateConfigOnServer(true);
}

// Push config changes to API
async function updateConfigOnServer(showAlert = false) {
  try {
    const res = await fetch('/api/config', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(activeConfig)
    });
    const result = await res.json();
    if (result.success && showAlert) {
      alert('Konfigurasi penulis berhasil disimpan!');
    }
  } catch (err) {
    console.error('Error saving config to server:', err);
  }
}

// Poll Transaction Logs
async function pollLogs() {
  try {
    const res = await fetch('/api/logs');
    const logs = await res.json();
    
    if (logs.length !== lastLogCount) {
      renderLogs(logs);
      lastLogCount = logs.length;
    }
  } catch (err) {
    console.error('Error polling logs:', err);
  }
}

// Render Matrix-style terminal logs
function renderLogs(logs) {
  const viewport = document.getElementById('logViewport');
  const isScrolledToBottom = viewport.scrollHeight - viewport.clientHeight <= viewport.scrollTop + 30;

  viewport.innerHTML = '';
  
  if (logs.length === 0) {
    viewport.innerHTML = '<div class="log-item">Menunggu log transaksi bot...</div>';
    return;
  }
  
  logs.forEach(log => {
    const logItem = document.createElement('div');
    logItem.className = 'log-item';
    
    // Type styling
    let typeClass = `log-type-${log.type}`;
    logItem.innerHTML = `
      <span class="log-time">[${log.timestamp}]</span> 
      <span class="${typeClass}">[${log.type.toUpperCase()}]</span> 
      ${log.text}
    `;
    viewport.appendChild(logItem);
  });
  
  // Auto scroll if user was already at the bottom
  if (isScrolledToBottom) {
    viewport.scrollTop = viewport.scrollHeight;
  }
}

// Clear display logs
function clearLogsDisplay() {
  document.getElementById('logViewport').innerHTML = '<div class="log-item">Log dibersihkan pada layar. Menunggu log baru...</div>';
  lastLogCount = 0;
}
