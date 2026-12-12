(() => {
  'use strict';
  const boot = window.IMAGEHOST || {};
  const API = boot.apiUrl || new URL('../api.php', document.baseURI).href;
  let requestMode = 'image';
  const $ = (id) => document.getElementById(id);
  let toastTimer;

  const themeIcons = {
    dark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/></svg>',
    light: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
  };
  function currentTheme() { return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light'; }
  function applyTheme(theme) {
    document.documentElement.dataset.theme = theme;
    try { localStorage.setItem('imagehost_theme', theme); } catch (_) {}
    const button = $('themeToggle');
    if (button) button.innerHTML = theme === 'dark' ? themeIcons.light : themeIcons.dark;
  }
  applyTheme(currentTheme());

  function toast(message, error = false) {
    const el = $('toast');
    el.textContent = message;
    el.className = 'toast show' + (error ? ' error' : '');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.className = 'toast'; }, 2800);
  }

  async function copyText(text) {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return true;
      }
    } catch (_) {}
    try {
      const area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.cssText = 'position:fixed;top:-9999px;left:-9999px;opacity:0';
      document.body.appendChild(area);
      area.select();
      const ok = document.execCommand('copy');
      area.remove();
      return ok;
    } catch (_) { return false; }
  }

  async function request(action, options = {}) {
    const method = options.method || 'GET';
    const headers = Object.assign({}, options.headers || {});
    if (method === 'POST' && boot.csrf) headers['X-CSRF-Token'] = boot.csrf;
    const prefix = requestMode === 'video' ? 'video=' : 'img=';
    let url = API + '?' + prefix + '&action=' + encodeURIComponent(action);
    if (options.query) url += '&' + new URLSearchParams(options.query).toString();
    const response = await fetch(url, {
      method,
      headers,
      body: options.body || null,
      credentials: 'same-origin'
    });
    const text = await response.text();
    let result;
    try { result = JSON.parse(text); } catch (_) {
      throw new Error('服务器返回异常（HTTP ' + response.status + '）');
    }
    if (!response.ok || result.code !== 0) throw new Error(result.msg || '请求失败');
    return result.data;
  }

  function post(action, values = {}) {
    return request(action, { method: 'POST', body: new URLSearchParams(values) });
  }

  function escapeHtml(value) {
    return String(value).replace(/[&<>'"]/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[char]));
  }

  function formatSize(bytes) {
    bytes = Number(bytes) || 0;
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(0) + ' KB';
    return bytes + ' B';
  }

  function formatDuration(seconds) {
    seconds = Math.max(0, Math.floor(Number(seconds) || 0));
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds % 3600 / 60);
    const rest = seconds % 60;
    return (hours ? hours + ':' + String(minutes).padStart(2, '0') : minutes) + ':' + String(rest).padStart(2, '0');
  }

  function displayMediaName(media, mode) {
    const custom = String(media.name || '').trim();
    if (custom) return custom;
    const parts = String(media.file || '').split('/');
    const stored = parts[parts.length - 1] || '';
    return stored || String(media.original || '');
  }

  if (!boot.loggedIn) {
    $('loginForm').addEventListener('submit', async (event) => {
      event.preventDefault();
      const button = event.target.querySelector('button');
      button.disabled = true;
      $('loginError').textContent = '';
      try {
        await post('login', {password: $('password').value});
        location.reload();
      } catch (error) {
        $('loginError').textContent = error.message;
        button.disabled = false;
      }
    });
    $('themeToggle')?.addEventListener('click', () => applyTheme(currentTheme() === 'dark' ? 'light' : 'dark'));
    return;
  }

  $('themeToggle')?.addEventListener('click', () => applyTheme(currentTheme() === 'dark' ? 'light' : 'dark'));

  const state = {
    mode: 'image', view: 'grid', groups: [], group: '', page: 1, pages: 1, total: 0,
    groupsByMode: {image: [], video: []}, groupByMode: {image: '', video: ''}, pageByMode: {image: 1, video: 1},
    items: [], selected: new Set(), queue: [], running: false
  };
  let listLoadVersion = 0;
  const isVideo = () => state.mode === 'video';
  const mediaName = () => isVideo() ? '视频' : '图片';

  function currentGroup() {
    return state.groups.find((group) => String(group.id) === state.group);
  }

  function findGroup(id) {
    return state.groups.find((group) => String(group.id) === String(id));
  }

  function findImage(id) {
    return state.items.find((image) => String(image.id) === String(id));
  }

  async function loadGroups(keepSelection = true) {
    const mode = state.mode;
    const groups = await request('groups');
    if (mode !== state.mode) return;
    state.groupsByMode[mode] = groups;
    state.groups = groups;
    if (!keepSelection || !currentGroup()) {
      state.group = groups.length ? String(groups[0].id) : '';
      state.page = 1;
      state.selected.clear();
    }
    state.groupByMode[mode] = state.group;
    state.pageByMode[mode] = state.page;
    renderGroups();
    renderCurrentGroup();
  }

  function renderGroups() {
    const renameIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m4 20 4.2-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>';
    const deleteIcon = '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M9 7V5h6v2m-8 0 1 13h8l1-13" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    $('groupTotal').textContent = state.groups.length;
    const query = ($('groupSearch')?.value || '').trim().toLowerCase();
    const groups = query
      ? state.groups.filter((group) => String(group.name).toLowerCase().includes(query)
          || String(group.id).toLowerCase().includes(query))
      : state.groups;
    $('groupList').innerHTML = groups.length ? groups.map((group) => {
      const id = String(group.id);
      const name = escapeHtml(group.name);
      return '<div class="group-item ' + (id === state.group ? 'active' : '') + '" data-group="' + escapeHtml(id) + '" role="button" tabindex="0">' +
        '<span class="group-name">' + name + '</span><span class="num">' + Number(group.count) + '</span>' +
        '<span class="group-actions">' +
          '<button type="button" class="group-action" data-group-action="rename" title="重命名分组" aria-label="重命名' + name + '">' + renameIcon + '</button>' +
          '<button type="button" class="group-action danger" data-group-action="delete" title="删除分组" aria-label="删除' + name + '">' + deleteIcon + '</button>' +
        '</span></div>';
    }).join('') : '<div class="group-empty">' + (query ? '没有匹配的分组' : '请先创建分组') + '</div>';
  }

  function renderCurrentGroup() {
    const group = currentGroup();
    const setText = (node, value) => { if (node) node.textContent = value; };
    setText($('currentName'), group ? group.name : '暂无' + mediaName() + '分组');
    for (const id of ['renameBtn', 'deleteGroupBtn']) {
      const button = $(id);
      if (button) button.disabled = !group;
    }
    setText($('parallelText'), '并发上传：' + boot.parallel + ' 个任务');
    setText($('uploadTitle'), '上传' + mediaName());
    setText($('uploadSummary'), isVideo() ? '支持 MP4 / WebM / OGG / MOV / AVI / MKV / FLV / MPEG' : '支持 JPG / PNG / GIF / WebP / BMP');
    setText($('dropTitle'), isVideo() ? '拖拽视频到这里，或点击选择' : '拖拽图片到这里，或点击选择');
    setText($('dropDesc'), isVideo() ? '视频原样存储，不做转码；单个最大 ' + (boot.maxVideoSize || '200 MB') : '支持多选、粘贴上传，多文件并发传输');
    const compressLabel = $('compressCheck')?.closest('label');
    if (compressLabel) compressLabel.classList.toggle('hidden', isVideo());
    const fileInput = $('fileInput');
    if (fileInput) fileInput.accept = isVideo() ? 'video/mp4,video/webm,video/ogg,video/quicktime,video/x-msvideo,video/x-matroska,video/x-flv,video/mpeg,.mp4,.webm,.ogv,.mov,.avi,.mkv,.flv,.mpeg' : 'image/jpeg,image/png,image/gif,image/webp,image/bmp';
    const libraryTitle = $('libraryTitle') || document.querySelector('.library-tools')?.previousElementSibling?.querySelector('h3');
    setText(libraryTitle, mediaName() + '库');
    const searchInput = $('searchInput');
    if (searchInput) searchInput.placeholder = '搜索当前' + mediaName() + '分组…';
    const newGroupForm = $('newGroupForm');
    if (newGroupForm) {
      setText(newGroupForm.querySelector('h2'), '创建独立' + mediaName() + '分组');
      const labels = newGroupForm.querySelectorAll('.ng-label');
      if (labels[1]) labels[1].textContent = '访问路径（英文，决定' + mediaName() + '链接）';
    }
    const renameInput = $('renameNewId');
    const renameLabel = renameInput?.closest('label') || renameInput?.previousElementSibling;
    const renameHint = $('renameIdHint') || renameLabel?.querySelector('span') || (renameLabel?.tagName === 'SPAN' ? renameLabel : null);
    setText(renameHint, '访问路径（英文，决定文件夹名与' + mediaName() + '链接）');
    const renameWarning = document.querySelector('.rename-warn');
    if (renameWarning) renameWarning.innerHTML = '修改访问路径后，该分组下所有' + mediaName() + '链接 <code>/' + (isVideo() ? 'videos' : 'imgs') + '/旧路径/…</code> 及随机地址 <code>/api.php?' + (isVideo() ? 'video' : 'img') + '=旧路径</code> 将失效，请及时更新外部引用。';
    const menuOpen = imageMenu.querySelector('[data-action="open"]');
    if (menuOpen?.lastChild) menuOpen.lastChild.textContent = isVideo() ? '打开视频' : '打开原图';
    const menuDelete = imageMenu.querySelector('[data-action="delete"]');
    if (menuDelete?.lastChild) menuDelete.lastChild.textContent = '删除' + mediaName();
    imageMenu.querySelector('[data-action="markdown"]')?.classList.toggle('hidden', isVideo());
  }

  async function selectGroup(id) {
    if (state.group === id) return;
    state.groupByMode[state.mode] = id;
    state.group = id;
    state.page = 1;
    state.selected.clear();
    $('searchInput').value = '';
    renderGroups();
    renderCurrentGroup();
    await loadImages();
  }

  async function switchMode(mode) {
    if (mode === state.mode) return;
    if (state.running) { toast('请等待当前上传队列完成后再切换', true); return; }
    state.groupByMode[state.mode] = state.group;
    state.pageByMode[state.mode] = state.page;
    state.mode = mode;
    requestMode = mode;
    state.groups = state.groupsByMode[mode];
    state.group = state.groupByMode[mode];
    state.page = state.pageByMode[mode];
    state.items = [];
    state.selected.clear();
    $('searchInput').value = '';
    $('groupSearch').value = '';
    document.querySelectorAll('.mode-btn').forEach((button) => {
      const active = button.dataset.mode === mode;
      button.classList.toggle('active', active);
      button.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    renderGroups();
    renderCurrentGroup();
    renderImages();
    try { await loadGroups(); await loadImages(); }
    catch (error) { toast(error.message, true); }
  }

  async function loadImages() {
    const mode = state.mode;
    const group = state.group;
    const version = ++listLoadVersion;
    if (!group) {
      state.items = [];
      state.total = 0;
      state.pages = 1;
      renderImages();
      return;
    }
    try {
      const data = await request('list', {query: {
        group, page: state.page, per_page: 30, q: $('searchInput').value.trim()
      }});
      if (mode !== state.mode || version !== listLoadVersion || group !== state.group) return;
      state.items = data.items;
      state.total = Number(data.total);
      state.pages = Number(data.pages);
      state.page = Number(data.page);
      state.groupByMode[mode] = group;
      state.pageByMode[mode] = state.page;
      state.selected.clear();
      renderImages();
    } catch (error) {
      if (mode === state.mode && version === listLoadVersion) toast(error.message, true);
    }
  }

  function renderImages() {
    $('imageGrid').classList.toggle('list-view', state.view === 'list');
    $('libraryTotal').textContent = state.total + ' 个' + mediaName();
    $('pageText').textContent = state.page + ' / ' + state.pages;
    $('prevBtn').disabled = state.page <= 1;
    $('nextBtn').disabled = state.page >= state.pages;
    if (!state.group) {
      $('imageGrid').innerHTML = '<div class="empty-grid">请先创建一个' + mediaName() + '分组</div>';
      return;
    }
    if (!state.items.length) {
      $('imageGrid').innerHTML = '<div class="empty-grid">当前分组暂无' + mediaName() + '</div>';
      return;
    }
    $('imageGrid').innerHTML = state.items.map((image) => {
      const id = String(image.id);
      const url = escapeHtml(image.url);
      const displayName = displayMediaName(image, state.mode);
      const preview = isVideo()
        ? '<div class="thumb video-thumb" data-preview="' + escapeHtml(id) + '" role="button" tabindex="0" aria-label="放大预览' + escapeHtml(displayName) + '"><video src="' + url + '" controls preload="metadata" muted playsinline aria-label="播放' + escapeHtml(displayName) + '"></video><span class="video-play-hint" aria-hidden="true">▶ 点击播放</span><span class="video-duration">' + formatDuration(image.duration) + '</span></div>'
        : '<div class="thumb" data-preview="' + escapeHtml(id) + '" role="button" tabindex="0" aria-label="放大预览' + escapeHtml(displayName) + '"><img loading="lazy" decoding="async" src="' + url + '" alt="' + escapeHtml(displayName) + '"></div>';
      const dimensions = Number(image.width) > 0 ? Number(image.width) + '×' + Number(image.height) : '分辨率未知';
      return '<article class="image-card" data-id="' + escapeHtml(id) + '">' + preview +
        '<input type="checkbox" aria-label="选择' + mediaName() + '" data-select="' + escapeHtml(id) + '" ' + (state.selected.has(id) ? 'checked' : '') + '>' +
        '<div class="image-info"><div class="image-name" title="' + escapeHtml(displayName) + '">' + escapeHtml(displayName) + '</div>' +
        '<div class="image-meta"><span>' + dimensions + '</span><span>' + formatSize(image.size) + '</span></div>' +
        '<div class="image-actions"><button type="button" data-rename="' + escapeHtml(id) + '">重命名</button><button type="button" data-copy="' + url + '">复制链接</button><button type="button" class="del" data-delete="' + escapeHtml(id) + '">删除</button></div></div></article>';
    }).join('');
  }

  let confirmResolve = null;
  function askConfirm(options) {
    return new Promise((resolve) => {
      confirmResolve = resolve;
      $('confirmTitle').textContent = options.title || '确认操作';
      $('confirmDesc').textContent = options.desc || '';
      $('confirmOk').textContent = options.okText || '确认删除';
      $('confirmError').textContent = '';
      $('confirmError').classList.add('hidden');
      const needInput = typeof options.expected === 'string';
      $('confirmOk').dataset.expected = needInput ? options.expected : '';
      $('confirmField').classList.toggle('hidden', !needInput);
      if (needInput) {
        $('confirmLabel').textContent = options.label || '';
        $('confirmInput').value = '';
      }
      $('confirmModal').classList.remove('hidden');
      setTimeout(() => (needInput ? $('confirmInput') : $('confirmOk')).focus(), 0);
    });
  }
  function closeConfirm(result) {
    if ($('confirmModal').classList.contains('hidden')) return;
    $('confirmModal').classList.add('hidden');
    const resolve = confirmResolve;
    confirmResolve = null;
    if (resolve) resolve(result);
  }
  $('confirmCancel').addEventListener('click', () => closeConfirm(false));
  $('confirmOk').addEventListener('click', () => {
    const expected = $('confirmField').classList.contains('hidden') ? null : $('confirmInput').value.trim();
    if (expected !== null && expected !== ($('confirmOk').dataset.expected || '')) {
      $('confirmError').textContent = '请输入 ' + ($('confirmOk').dataset.expected || '') + ' 以确认';
      $('confirmError').classList.remove('hidden');
      $('confirmInput').focus();
      return;
    }
    closeConfirm(true);
  });
  $('confirmModal').addEventListener('click', (event) => { if (event.target.id === 'confirmModal') closeConfirm(false); });
  $('confirmInput').addEventListener('keydown', (event) => { if (event.key === 'Enter') $('confirmOk').click(); });

  async function deleteImages(ids) {
    if (!ids.length) { toast('请先选择' + mediaName(), true); return; }
    if (!await askConfirm({title: '删除' + mediaName(), desc: '确定永久删除选中的 ' + ids.length + ' 个' + mediaName() + '吗？此操作不可恢复。'})) return;
    try {
      await post(isVideo() ? 'delete' : 'delete_images', {group: state.group, ids: JSON.stringify(ids)});
      toast(mediaName() + '已删除');
      await Promise.all([loadGroups(), loadImages()]);
    } catch (error) { toast(error.message, true); }
  }

  $('groupList').addEventListener('click', (event) => {
    const action = event.target.closest('[data-group-action]');
    if (action) {
      const id = action.closest('[data-group]')?.dataset.group;
      if (!id) return;
      if (action.dataset.groupAction === 'rename') openRenameModal(id);
      else if (action.dataset.groupAction === 'delete') deleteGroup(id).catch((error) => toast(error.message, true));
      return;
    }
    const button = event.target.closest('[data-group]');
    if (button) selectGroup(button.dataset.group).catch((error) => toast(error.message, true));
  });
  $('groupList').addEventListener('keydown', (event) => {
    if (event.target !== event.target.closest('.group-item')) return;
    if (event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault();
    const item = event.target.closest('[data-group]');
    if (item) selectGroup(item.dataset.group).catch((error) => toast(error.message, true));
  });

  const groupMenu = $('groupMenu');
  const imageMenu = $('imageMenu');
  let groupMenuId = '';
  let imageMenuId = '';
  function hideMenus() {
    groupMenu.classList.add('hidden');
    imageMenu.classList.add('hidden');
  }
  function placeMenu(menu, x, y) {
    menu.classList.remove('hidden');
    const rect = menu.getBoundingClientRect();
    menu.style.left = Math.max(8, Math.min(x, window.innerWidth - rect.width - 8)) + 'px';
    menu.style.top = Math.max(8, Math.min(y, window.innerHeight - rect.height - 8)) + 'px';
  }
  function showGroupMenu(x, y, id) {
    const group = findGroup(id);
    if (!group) return;
    groupMenuId = String(id);
    $('groupMenuTitle').textContent = group.name;
    hideMenus();
    placeMenu(groupMenu, x, y);
  }
  $('groupList').addEventListener('contextmenu', (event) => {
    const item = event.target.closest('[data-group]');
    if (!item) return;
    event.preventDefault();
    showGroupMenu(event.clientX, event.clientY, item.dataset.group);
  });
  groupMenu.addEventListener('click', async (event) => {
    const action = event.target.closest('[data-action]');
    if (!action) return;
    const id = groupMenuId;
    hideMenus();
    try {
      if (action.dataset.action === 'open') await selectGroup(id);
      else if (action.dataset.action === 'rename') openRenameModal(id);
      else if (action.dataset.action === 'delete') await deleteGroup(id);
    } catch (error) { toast(error.message, true); }
  });
  document.addEventListener('click', (event) => { if (!groupMenu.contains(event.target) && !imageMenu.contains(event.target)) hideMenus(); });
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    hideMenus();
    if (!$('renameModal').classList.contains('hidden')) closeRenameModal();
    if (!$('mediaRenameModal').classList.contains('hidden')) closeMediaRename();
    closeConfirm(false);
    closePreview();
  });
  window.addEventListener('scroll', hideMenus, true);
  window.addEventListener('resize', hideMenus);

  $('newGroupForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = new FormData(event.target);
    try {
      const group = await post('create_group', {id: form.get('id'), name: form.get('name')});
      event.target.reset();
      await loadGroups(false);
      state.group = String(group.id);
      renderGroups(); renderCurrentGroup();
      await Promise.all([loadGroups(), loadImages()]);
      toast('分组创建成功');
    } catch (error) { toast(error.message, true); }
  });

  let pendingRenameId = '';
  function openRenameModal(id = state.group) {
    const group = findGroup(id);
    if (!group) return;
    pendingRenameId = String(group.id);
    $('renameOldId').textContent = group.id;
    $('renameNewId').value = group.id;
    $('renameName').value = group.name;
    $('renameModal').classList.remove('hidden');
    setTimeout(() => $('renameName').focus(), 0);
  }
  function closeRenameModal() { $('renameModal').classList.add('hidden'); }

  let previewTrigger = null;
  let previewIndex = -1;
  function renderPreview(index) {
    if (index < 0 || index >= state.items.length) return;
    previewIndex = index;
    const image = state.items[index];
    const name = displayMediaName(image, state.mode);
    const stage = $('previewStage');
    const currentVideo = stage.querySelector('video');
    if (currentVideo) currentVideo.pause();
    stage.innerHTML = isVideo()
      ? '<video src="' + escapeHtml(image.url) + '" controls playsinline autoplay aria-label="' + escapeHtml(name) + '"></video>'
      : '<img src="' + escapeHtml(image.url) + '" alt="' + escapeHtml(name) + '">';
    $('previewCaption').textContent = name + ' · ' + formatSize(image.size) + ' · ' + (index + 1) + ' / ' + state.items.length;
    $('previewPrev').disabled = index <= 0;
    $('previewNext').disabled = index >= state.items.length - 1;
  }
  function openPreview(id) {
    const index = state.items.findIndex((item) => String(item.id) === String(id));
    if (index < 0) return;
    previewTrigger = document.activeElement;
    $('previewModal').classList.remove('hidden');
    renderPreview(index);
    $('previewClose').focus();
  }
  function closePreview() {
    if ($('previewModal').classList.contains('hidden')) return;
    const video = $('previewStage').querySelector('video');
    if (video) video.pause();
    $('previewStage').innerHTML = '';
    $('previewModal').classList.add('hidden');
    if (previewTrigger && document.contains(previewTrigger)) previewTrigger.focus();
    previewTrigger = null;
    previewIndex = -1;
  }
  function stepPreview(step) {
    if ($('previewModal').classList.contains('hidden')) return;
    renderPreview(previewIndex + step);
  }
  $('previewPrev').addEventListener('click', () => stepPreview(-1));
  $('previewNext').addEventListener('click', () => stepPreview(1));
  document.addEventListener('keydown', (event) => {
    if ($('previewModal').classList.contains('hidden')) return;
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    stepPreview(event.key === 'ArrowLeft' ? -1 : 1);
  }, true);
  $('previewClose').addEventListener('click', closePreview);
  $('previewModal').addEventListener('click', (event) => {
    if (event.target === $('previewModal') || event.target === $('previewStage')) closePreview();
  });
  let mediaRenameId = '';
  function openMediaRename(id) {
    const image = findImage(id);
    if (!image) return;
    mediaRenameId = String(image.id);
    const name = displayMediaName(image, state.mode);
    $('mediaRenameType').textContent = mediaName();
    $('mediaRenameOld').textContent = name;
    $('mediaRenameExt').textContent = (name.match(/\.[a-z0-9]{1,10}$/i) || [''])[0];
    $('mediaRenameName').value = name.replace(/\.[a-z0-9]{1,10}$/i, '') || name;
    $('mediaRenameModal').classList.remove('hidden');
    setTimeout(() => $('mediaRenameName').focus(), 0);
  }
  function closeMediaRename() { $('mediaRenameModal').classList.add('hidden'); }
  $('mediaRenameCancel').addEventListener('click', closeMediaRename);
  $('mediaRenameModal').addEventListener('click', (event) => { if (event.target.id === 'mediaRenameModal') closeMediaRename(); });
  $('mediaRenameForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    const name = $('mediaRenameName').value.trim();
    if (!name) { toast('请输入有效的名称', true); return; }
    const submitBtn = event.target.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    try {
      await post('rename_media', {group: state.group, id: mediaRenameId, name});
      closeMediaRename();
      toast(mediaName() + '已重命名');
      await loadImages();
    } catch (error) { toast(error.message, true); }
    finally { submitBtn.disabled = false; }
  });
  $('renameBtn')?.addEventListener('click', () => openRenameModal(state.group));
  $('renameCancel').addEventListener('click', closeRenameModal);
  $('renameModal').addEventListener('click', (event) => { if (event.target.id === 'renameModal') closeRenameModal(); });
  $('renameForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    const newId = $('renameNewId').value.trim();
    const name = $('renameName').value.trim();
    const submitBtn = event.target.querySelector('button[type="submit"]');
    if (!newId) { toast('请输入分组标识', true); return; }
    submitBtn.disabled = true;
    try {
      const group = await post('rename_group', {id: pendingRenameId, new_id: newId, name});
      closeRenameModal();
      if (state.group === pendingRenameId) state.group = String(group.id);
      await Promise.all([loadGroups(), loadImages()]);
      toast('分组已重命名');
    } catch (error) { toast(error.message, true); }
    finally { submitBtn.disabled = false; }
  });

  async function deleteGroup(id = state.group) {
    const group = findGroup(id);
    if (!group) return;
    if (!await askConfirm({
      title: '删除分组',
      desc: '删除分组“' + group.name + '”及其中的全部' + mediaName() + '？此操作不可恢复。',
      expected: String(group.id),
      label: '请输入分组标识 ' + group.id + ' 以确认删除',
      okText: '删除分组'
    })) return;
    try {
      await post('delete_group', {id: group.id});
      const wasCurrent = state.group === String(group.id);
      if (wasCurrent) state.group = '';
      await loadGroups(!wasCurrent);
      if (wasCurrent) await loadImages();
      toast('分组已删除');
    } catch (error) { toast(error.message, true); }
  }
  $('deleteGroupBtn')?.addEventListener('click', () => deleteGroup(state.group));

  $('logoutBtn').addEventListener('click', async () => {
    try { await post('logout'); location.reload(); } catch (error) { toast(error.message, true); }
  });
  $('refreshBtn').addEventListener('click', () => Promise.all([loadGroups(), loadImages()]).catch((e) => toast(e.message, true)));
  $('prevBtn').addEventListener('click', () => { if (state.page > 1) { state.page--; loadImages(); } });
  $('nextBtn').addEventListener('click', () => { if (state.page < state.pages) { state.page++; loadImages(); } });

  let searchTimer;
  $('searchInput').addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { state.page = 1; loadImages(); }, 300);
  });
  $('groupSearch').addEventListener('input', renderGroups);

  $('imageGrid').addEventListener('keydown', (event) => {
    const thumb = event.target.closest('.thumb[data-preview]');
    if (!thumb || event.target !== thumb) return;
    if (event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault();
    const card = thumb.closest('.image-card[data-id]');
    if (card) openPreview(card.dataset.id);
  });
  $('imageGrid').addEventListener('change', (event) => {
    const id = event.target.dataset.select;
    if (!id) return;
    event.target.checked ? state.selected.add(id) : state.selected.delete(id);
  });
  $('imageGrid').addEventListener('contextmenu', (event) => {
    const card = event.target.closest('.image-card[data-id]');
    if (!card) return;
    event.preventDefault();
    const image = findImage(card.dataset.id);
    if (!image) return;
    imageMenuId = String(image.id);
    $('imageMenuTitle').textContent = displayMediaName(image, state.mode);
    hideMenus();
    placeMenu(imageMenu, event.clientX, event.clientY);
  });
  imageMenu.addEventListener('click', async (event) => {
    const action = event.target.closest('[data-action]');
    if (!action) return;
    const image = findImage(imageMenuId);
    hideMenus();
    if (!image) return;
    const name = action.dataset.action;
    if (name === 'open') {
      window.open(image.url, '_blank', 'noopener');
    } else if (name === 'rename') {
      openMediaRename(String(image.id));
    } else if (name === 'copy' || name === 'markdown') {
      const text = name === 'copy' ? image.url : '![' + image.original + '](' + image.url + ')';
      if (await copyText(text)) toast(name === 'copy' ? '链接已复制' : 'Markdown 已复制');
      else prompt(name === 'copy' ? '复制图片链接' : '复制 Markdown', text);
    } else if (name === 'download') {
      const link = document.createElement('a');
      link.href = image.url;
      link.download = displayMediaName(image, state.mode);
      document.body.appendChild(link);
      link.click();
      link.remove();
    } else if (name === 'delete') {
      await deleteImages([String(image.id)]);
    }
  });
  $('imageGrid').addEventListener('click', async (event) => {
    const thumb = event.target.closest('.thumb[data-preview]');
    if (thumb) {
      const card = thumb.closest('.image-card[data-id]');
      if (card) openPreview(card.dataset.id);
      return;
    }
    const rename = event.target.closest('[data-rename]');
    if (rename) { openMediaRename(rename.dataset.rename); return; }
    const copy = event.target.closest('[data-copy]');
    const del = event.target.closest('[data-delete]');
    if (copy) {
      if (await copyText(copy.dataset.copy)) { copy.textContent = '已复制'; setTimeout(() => { copy.textContent = '复制链接'; }, 1200); }
      else prompt('复制图片链接', copy.dataset.copy);
    }
    if (del) deleteImages([del.dataset.delete]);
  });
  document.addEventListener('play', (event) => {
    const video = event.target;
    if (!(video instanceof HTMLVideoElement) || !video.closest('.video-thumb')) return;
    document.querySelectorAll('.video-thumb video').forEach((other) => {
      if (other !== video && !other.paused) other.pause();
    });
    const thumb = video.closest('.video-thumb');
    thumb.classList.remove('has-error');
    thumb.classList.add('is-playing');
  }, true);
  ['pause', 'ended'].forEach((name) => {
    document.addEventListener(name, (event) => {
      if (!(event.target instanceof HTMLVideoElement)) return;
      event.target.closest('.video-thumb')?.classList.remove('is-playing');
    }, true);
  });
  document.addEventListener('loadeddata', (event) => {
    if (!(event.target instanceof HTMLVideoElement)) return;
    event.target.closest('.video-thumb')?.classList.remove('has-error');
  }, true);
  document.addEventListener('error', (event) => {
    if (!(event.target instanceof HTMLVideoElement)) return;
    const thumb = event.target.closest('.video-thumb');
    if (!thumb) return;
    thumb.classList.remove('is-playing');
    thumb.classList.add('has-error');
    const hint = thumb.querySelector('.video-play-hint');
    if (hint) hint.textContent = '▶ 加载失败';
  }, true);
  $('selectAllBtn').addEventListener('click', () => {
    const allSelected = state.items.length && state.items.every((image) => state.selected.has(String(image.id)));
    state.items.forEach((image) => allSelected ? state.selected.delete(String(image.id)) : state.selected.add(String(image.id)));
    renderImages();
  });
  $('deleteSelectedBtn').addEventListener('click', () => deleteImages(Array.from(state.selected)));
  $('modeSwitch').addEventListener('click', (event) => {
    const button = event.target.closest('[data-mode]');
    if (button) switchMode(button.dataset.mode);
  });
  function setView(view) {
    if (view !== 'grid' && view !== 'list') return;
    state.view = view;
    try { localStorage.setItem('imagehost_view', view); } catch (_) {}
    $('imageGrid').classList.toggle('list-view', view === 'list');
    document.querySelectorAll('#viewSwitch [data-view]').forEach((button) => {
      const active = button.dataset.view === view;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
  }
  $('viewSwitch').addEventListener('click', (event) => {
    const button = event.target.closest('[data-view]');
    if (button) setView(button.dataset.view);
  });
  let savedView = 'grid';
  try { savedView = localStorage.getItem('imagehost_view') || 'grid'; } catch (_) {}
  setView(savedView);

  const drop = $('dropZone');
  const fileInput = $('fileInput');
  drop.addEventListener('click', () => state.group ? fileInput.click() : toast('请先创建分组', true));
  drop.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') fileInput.click(); });
  fileInput.addEventListener('change', () => { enqueueFiles(fileInput.files); fileInput.value = ''; });
  for (const name of ['dragenter', 'dragover']) drop.addEventListener(name, (event) => { event.preventDefault(); drop.classList.add('dragging'); });
  for (const name of ['dragleave', 'drop']) drop.addEventListener(name, (event) => { event.preventDefault(); drop.classList.remove('dragging'); });
  drop.addEventListener('drop', (event) => enqueueFiles(event.dataTransfer.files));
  document.addEventListener('paste', (event) => {
    if (event.target.matches('input,textarea')) return;
    const files = Array.from(event.clipboardData?.files || []);
    if (files.length) enqueueFiles(files);
  });

  function enqueueFiles(files) {
    if (!state.group) { toast('请先创建分组', true); return; }
    const videoTypes = /\.(mp4|webm|ogv|ogg|mov|avi|mkv|flv|mpe?g)$/i;
    const filesToUpload = Array.from(files || []).filter((file) => isVideo()
      ? (file.type.startsWith('video/') || videoTypes.test(file.name))
      : (file.type.startsWith('image/') || /\.(jpe?g|png|gif|webp|bmp)$/i.test(file.name)));
    if (!filesToUpload.length) { toast('没有可上传的' + mediaName(), true); return; }
    if (isVideo() && Number(boot.maxVideoBytes) > 0) {
      const oversized = filesToUpload.find((file) => file.size > Number(boot.maxVideoBytes));
      if (oversized) {
        toast('视频“' + oversized.name + '”超过 ' + (boot.maxVideoSize || '上传上限') + '，未加入队列', true);
        return;
      }
    }
    for (const file of filesToUpload) {
      const item = {
        key: Date.now().toString(36) + Math.random().toString(36).slice(2),
        file, group: state.group, mode: state.mode, status: 'waiting', progress: 0, node: null
      };
      state.queue.push(item);
      createQueueItem(item);
    }
    runQueue();
  }

  function createQueueItem(item) {
    const node = document.createElement('div');
    node.className = 'queue-item';
    node.innerHTML = '<div class="queue-name" title="' + escapeHtml(item.file.name) + '">' + escapeHtml(item.file.name) + '</div><div class="queue-status">等待上传</div><div class="progress"><i></i></div>';
    item.node = node;
    $('queue').appendChild(node);
  }

  function updateQueueItem(item, status, text, progress) {
    item.status = status;
    if (typeof progress === 'number') item.progress = progress;
    item.node.className = 'queue-item ' + (status === 'done' ? 'done' : status === 'error' ? 'error' : '');
    item.node.querySelector('.queue-status').textContent = text;
    item.node.querySelector('.progress i').style.width = item.progress + '%';
  }

  async function runQueue() {
    if (state.running) return;
    state.running = true;
    $('uploadSummary').textContent = '正在处理上传队列…';
    const workers = Array.from({length: boot.parallel}, async () => {
      while (true) {
        const item = state.queue.find((entry) => entry.status === 'waiting');
        if (!item) break;
        updateQueueItem(item, 'working', '准备中', 0);
        try {
          const prepared = await prepareFile(item);
          const record = await uploadFile(item, prepared);
          updateQueueItem(item, 'done', '上传成功', 100);
          item.node.querySelector('.queue-name').innerHTML = '<a href="' + escapeHtml(item.url) + '" target="_blank" rel="noopener" style="color:var(--primary);text-decoration:none">' + escapeHtml(displayMediaName(record, item.mode)) + '</a>';
        } catch (error) {
          updateQueueItem(item, 'error', error.message, item.progress);
        }
      }
    });
    await Promise.all(workers);
    state.running = false;
    const failed = state.queue.filter((item) => item.status === 'error').length;
    $('uploadSummary').textContent = failed ? '队列完成，部分文件失败' : '队列完成';
    await Promise.all([loadGroups(), loadImages()]);
    if (state.queue.some((item) => item.status === 'waiting')) runQueue();
  }

  async function prepareFile(item) {
    const file = item.file;
    if (item.mode === 'video' || !$('compressCheck').checked || file.type === 'image/gif' || file.size < 300 * 1024 || !('Blob' in window)) {
      return {blob: file, name: file.name};
    }
    updateQueueItem(item, 'working', '本地压缩', 0);
    try {
      const result = await compressInBrowser(file);
      const saved = Math.max(0, Math.round((1 - result.blob.size / file.size) * 100));
      updateQueueItem(item, 'working', saved > 0 ? '已减 ' + saved + '%' : '准备上传', 0);
      return result;
    } catch (_) {
      return {blob: file, name: file.name};
    }
  }

  async function compressInBrowser(file) {
    let bitmap;
    let objectUrl = '';
    if ('createImageBitmap' in window) {
      bitmap = await createImageBitmap(file);
    } else {
      objectUrl = URL.createObjectURL(file);
      bitmap = await new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = reject;
        image.src = objectUrl;
      });
    }
    try {
      const sourceWidth = bitmap.width || bitmap.naturalWidth;
      const sourceHeight = bitmap.height || bitmap.naturalHeight;
      const scale = Math.min(1, boot.maxSide / Math.max(sourceWidth, sourceHeight));
      if (file.size < boot.threshold && scale === 1) return {blob: file, name: file.name};
      const canvas = document.createElement('canvas');
      canvas.width = Math.max(1, Math.round(sourceWidth * scale));
      canvas.height = Math.max(1, Math.round(sourceHeight * scale));
      // alpha:false + 白底：去除透明通道，让输出的 WebP 为标准 VP8（带 alpha 的 VP8X 宝塔无法生成缩略图）。
      const context = canvas.getContext('2d', {alpha: false});
      context.fillStyle = '#ffffff';
      context.fillRect(0, 0, canvas.width, canvas.height);
      context.imageSmoothingEnabled = true;
      context.imageSmoothingQuality = 'high';
      context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      const outputType = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
      const blob = await new Promise((resolve) => canvas.toBlob(resolve, outputType, 0.84));
      if (!blob || (scale === 1 && blob.size >= file.size)) return {blob: file, name: file.name};
      const extension = blob.type === 'image/jpeg' ? 'jpg' : blob.type === 'image/webp' ? 'webp' : 'png';
      const name = file.name.replace(/\.[^.]+$/, '') + '.' + extension;
      return {blob, name};
    } finally {
      if (bitmap.close) bitmap.close();
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    }
  }

  function uploadFile(item, prepared) {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', API + '?' + (item.mode === 'video' ? 'video=' : 'img=') + '&action=upload');
      xhr.setRequestHeader('X-CSRF-Token', boot.csrf);
      xhr.upload.onprogress = (event) => {
        if (event.lengthComputable) {
          const progress = Math.round(event.loaded / event.total * 100);
          updateQueueItem(item, 'working', '上传 ' + progress + '%', progress);
        }
      };
      xhr.onerror = () => reject(new Error('网络错误'));
      xhr.onload = () => {
        let result;
        try { result = JSON.parse(xhr.responseText); } catch (_) { reject(new Error('HTTP ' + xhr.status)); return; }
        if (xhr.status >= 200 && xhr.status < 300 && result.code === 0) {
          item.url = result.data.url;
          resolve(result.data);
        } else reject(new Error(result.msg || '上传失败'));
      };
      const form = new FormData();
      form.append('group', item.group);
      form.append('file', prepared.blob, prepared.name);
      updateQueueItem(item, 'working', '开始上传', 0);
      xhr.send(form);
    });
  }

  (async () => {
    renderCurrentGroup();
    try { await loadGroups(false); await loadImages(); }
    catch (error) { toast(error.message, true); }
  })();
})();
