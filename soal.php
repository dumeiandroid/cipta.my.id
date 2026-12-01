<?php
declare(strict_types=1);

/* =======================================================
   KONFIGURASI
   ======================================================= */

$BASE_DIR    = __DIR__;
$CONFIG_FILE = __DIR__ . '/tabs.json';

$defaultFolders = [
    'psikotest',
    'psikotest/simpel',
    'psikotest/simpel1',
    'psikotest/simpel2',
    'psikotest/simpel3',
    'psikotest/simpel_new',
    'who',
    'who1',
    'who1a',
    'who2',
];

if (is_file($CONFIG_FILE)) {
    $decoded = json_decode((string)file_get_contents($CONFIG_FILE), true);
    $folders = is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded))) : $defaultFolders;
} else {
    $folders = $defaultFolders;
}

/* =======================================================
   HELPER
   ======================================================= */

function safeFilePath(string $folder, string $filename, string $baseDir, array $allowed): ?string {
    if (!in_array($folder, $allowed, true)) return null;
    if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'txt') return null;

    $folderPath = realpath($baseDir . DIRECTORY_SEPARATOR . $folder);
    if ($folderPath === false || !is_dir($folderPath)) return null;

    $filePath = realpath($folderPath . DIRECTORY_SEPARATOR . $filename);
    if ($filePath === false || !is_file($filePath)) return null;

    if (strpos($filePath, $folderPath . DIRECTORY_SEPARATOR) !== 0) return null;

    return $filePath;
}

function previewFirst($content, int $len = 50): string {
    if (function_exists('mb_substr')) {
        $s = mb_substr($content, 0, $len, 'UTF-8');
    } else {
        $s = substr($content, 0, $len);
    }
    return trim((string)preg_replace('/\s+/u', ' ', $s));
}

function extractTitle(string $content): string {
    $content = trim($content);
    if ($content === '') return '';

    $data = json_decode($content, true);
    if (!is_array($data)) return '';

    if (isset($data['meta']['title']) && is_string($data['meta']['title'])) {
        return $data['meta']['title'];
    }
    if (isset($data['title']) && is_string($data['title'])) {
        return $data['title'];
    }
    return '';
}

/* =======================================================
   ENDPOINT AJAX
   ======================================================= */

// 1. Endpoint: Simpan / Edit file
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $folder   = (string)($_POST['folder'] ?? '');
    $filename = (string)($_POST['file']   ?? '');
    $content  = (string)($_POST['content'] ?? '');
    
    $path = safeFilePath($folder, $filename, $BASE_DIR, $folders);

    if ($path === null) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'File tidak diizinkan atau tidak ditemukan.']);
        exit;
    }

    if (!is_writable($path)) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'File tidak memiliki izin tulis (writable).']);
        exit;
    }

    @file_put_contents($path, $content);

    $newTitle = extractTitle($content);
    $newPreview = previewFirst($content, 50);
    $newSearch = strtolower($filename . ' ' . $newTitle . ' ' . $newPreview);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'  => 'success',
        'title'   => $newTitle,
        'preview' => $newPreview,
        'search'  => $newSearch
    ]);
    exit;
}

// 2. Endpoint: Tambah file baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $folder   = (string)($_POST['folder'] ?? '');
    $filename = trim((string)($_POST['filename'] ?? ''));
    $content  = (string)($_POST['content'] ?? '');

    if (!in_array($folder, $folders, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder tidak valid.']); exit;
    }
    
    if ($filename === '') {
        echo json_encode(['status' => 'error', 'message' => 'Nama file tidak boleh kosong.']); exit;
    }

    // Pastikan berekstensi .txt
    if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'txt') {
        $filename .= '.txt';
    }

    // Cegah path traversal
    $filename = basename($filename);

    $folderPath = realpath($BASE_DIR . DIRECTORY_SEPARATOR . $folder);
    if ($folderPath === false || !is_dir($folderPath)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder fisik tidak ditemukan.']); exit;
    }

    $targetPath = $folderPath . DIRECTORY_SEPARATOR . $filename;

    if (file_exists($targetPath)) {
        echo json_encode(['status' => 'error', 'message' => 'File dengan nama tersebut sudah ada.']); exit;
    }

    if (!is_writable($folderPath)) {
        echo json_encode(['status' => 'error', 'message' => 'Folder tidak memiliki izin tulis.']); exit;
    }

    @file_put_contents($targetPath, $content);

    $newTitle = extractTitle($content);
    $newPreview = previewFirst($content, 50);
    $newSearch = strtolower($filename . ' ' . $newTitle . ' ' . $newPreview);

    echo json_encode([
        'status'   => 'success',
        'filename' => $filename,
        'title'    => $newTitle,
        'preview'  => $newPreview,
        'search'   => $newSearch
    ]);
    exit;
}

// 3. Endpoint: Hapus file
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $folder   = (string)($_POST['folder'] ?? '');
    $filename = (string)($_POST['file']   ?? '');

    $path = safeFilePath($folder, $filename, $BASE_DIR, $folders);

    if ($path === null) {
        echo json_encode(['status' => 'error', 'message' => 'File tidak valid atau tidak ditemukan.']); exit;
    }

    if (!is_writable($path)) {
        echo json_encode(['status' => 'error', 'message' => 'File tidak bisa dihapus (permission denied).']); exit;
    }

    if (@unlink($path)) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Gagal menghapus file.']);
    }
    exit;
}

// 4. Endpoint: Baca file (popup)
if (($_GET['action'] ?? '') === 'file') {
    $folder   = (string)($_GET['folder'] ?? '');
    $filename = (string)($_GET['file']   ?? '');
    $path     = safeFilePath($folder, $filename, $BASE_DIR, $folders);

    if ($path === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'File tidak ditemukan atau tidak diizinkan.';
        exit;
    }

    header('Content-Type: text/plain; charset=utf-8');
    readfile($path);
    exit;
}

/* =======================================================
   AMBIL DAFTAR FILE .TXT PER FOLDER
   ======================================================= */

$filesByFolder = [];
foreach ($folders as $folder) {
    $list = [];
    $dir  = $BASE_DIR . DIRECTORY_SEPARATOR . $folder;
    if (is_dir($dir)) {
        foreach (new DirectoryIterator($dir) as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'txt') {
                $list[] = $f->getFilename();
            }
        }
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);
    }
    $filesByFolder[$folder] = $list;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>File Viewer</title>
<style>
    body { font-family: system-ui, Arial, sans-serif; margin: 20px; color: #222; }
    h2   { margin: 0 0 16px; }
    .tabs { display: flex; flex-wrap: wrap; gap: 4px; border-bottom: 2px solid #ccc; }
    .tab-btn {
        padding: 8px 14px; border: 1px solid #ccc; border-bottom: none;
        background: #f1f1f1; cursor: pointer; border-radius: 6px 6px 0 0;
        font-size: 14px;
    }
    .tab-btn.active { background: #fff; font-weight: 600; }
    .tab-panel { display: none; padding: 12px; border: 1px solid #ccc; border-top: none; }
    .tab-panel.active { display: block; }

    .toolbar { display: flex; justify-content: space-between; margin-bottom: 10px; flex-wrap: wrap; gap: 10px; }
    .search-box {
        flex: 1; max-width: 380px; padding: 8px 12px;
        border: 1px solid #ccc; border-radius: 6px; font-size: 14px;
    }
    .btn-add {
        background: #06c; color: #fff; border: none; border-radius: 6px;
        padding: 8px 16px; font-size: 14px; cursor: pointer; font-weight: 600;
    }
    .btn-add:hover { background: #0050a0; }

    table { border-collapse: collapse; width: 100%; font-size: 14px; }
    th, td { border: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; }
    th { background: #f5f5f5; }
    td.content { cursor: pointer; color: #06c; }
    td.content:hover { text-decoration: underline; }
    .empty { color: #999; font-style: italic; padding: 8px 0; }
    .no-result { color: #b00; font-style: italic; padding: 8px 0; display: none; }

    .btn-delete {
        background: none; border: none; color: #d00; cursor: pointer; font-size: 16px;
    }
    .btn-delete:hover { color: #f00; text-decoration: underline; }

    /* Modal General */
    .modal-backdrop {
        position: fixed; inset: 0; background: rgba(0,0,0,.5);
        display: none; align-items: center; justify-content: center; z-index: 1000;
    }
    .modal-backdrop.show { display: flex; }
    .modal {
        background: #fff; width: 90%; max-width: 820px; max-height: 85vh;
        display: flex; flex-direction: column; border-radius: 8px; overflow: hidden;
        box-shadow: 0 20px 60px rgba(0,0,0,.3);
    }
    .modal-header {
        padding: 12px 16px; border-bottom: 1px solid #ddd;
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
    }
    .modal-header strong { word-break: break-all; }
    .modal-actions { display: flex; gap: 8px; align-items: center; }
    .modal-actions button {
        background: none; border: none; font-size: 18px; cursor: pointer;
        padding: 4px 6px; border-radius: 4px; line-height: 1; transition: background 0.2s;
    }
    .modal-actions button:hover { background: #eee; }
    .modal-actions button:disabled { opacity: 0.5; cursor: not-allowed; }
    .modal-body {
        padding: 16px; overflow: auto;
        font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 13px;
        flex: 1; display: flex; flex-direction: column;
    }
    .modal-body .content-view { white-space: pre-wrap; word-wrap: break-word; }
    .modal-body textarea {
        flex: 1; width: 100%; min-height: 300px;
        border: 1px solid #ccc; padding: 10px; border-radius: 4px;
        font-family: inherit; font-size: inherit; resize: none; outline: none;
    }
    .modal-body textarea:focus { border-color: #06c; }
    .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; line-height: 1; }

    /* Form di Modal Tambah */
    .form-group { margin-bottom: 12px; display: flex; flex-direction: column; font-family: system-ui, sans-serif; }
    .form-group label { margin-bottom: 4px; font-weight: 600; font-size: 14px; }
    .form-group input[type="text"] { padding: 8px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
    .modal-footer { padding: 12px 16px; border-top: 1px solid #ddd; display: flex; justify-content: flex-end; gap: 8px; }
    .btn-primary, .btn-secondary, .btn-danger { padding: 8px 16px; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; }
    .btn-primary { background: #06c; color: #fff; }
    .btn-secondary { background: #eee; color: #333; }
    .btn-danger { background: #d00; color: #fff; }
    .btn-primary:disabled, .btn-danger:disabled { opacity: 0.5; cursor: not-allowed; }
</style>
</head>
<body>

<h2>📁 File Viewer</h2>

<div class="tabs" id="tabs">
    <?php foreach ($folders as $i => $folder): ?>
        <button class="tab-btn<?= $i === 0 ? ' active' : '' ?>"
                data-target="panel-<?= $i ?>"><?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?></button>
    <?php endforeach; ?>
</div>

<?php foreach ($folders as $i => $folder): ?>
    <?php $files = $filesByFolder[$folder] ?? []; ?>
    <div class="tab-panel<?= $i === 0 ? ' active' : '' ?>" id="panel-<?= $i ?>" data-folder="<?= htmlspecialchars($folder) ?>">

        <div class="toolbar">
            <input type="text" class="search-box" placeholder="Cari nama file / title / isi…" autocomplete="off">
            <button class="btn-add" onclick="openAddModal('<?= htmlspecialchars($folder) ?>')">+ Tambah File</button>
        </div>

        <?php if (empty($files)): ?>
            <div class="empty" style="display:block;">Tidak ada file <code>.txt</code> di folder <code><?= htmlspecialchars($folder) ?></code></div>
            <table style="display:none;">
        <?php else: ?>
            <div class="empty" style="display:none;"></div>
            <table>
        <?php endif; ?>
                <thead>
                    <tr>
                        <th style="width:50px">No</th>
                        <th style="width:20%">Nama File</th>
                        <th style="width:25%">Title</th>
                        <th>Isi (50 karakter pertama)</th>
                        <th style="width:70px; text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($files as $n => $file):
                    $path    = $BASE_DIR . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . $file;
                    $raw     = (string)@file_get_contents($path);
                    $title   = extractTitle($raw);
                    $preview = previewFirst($raw, 50);
                    $haystack = strtolower($file . ' ' . $title . ' ' . $preview);
                ?>
                    <tr data-search="<?= htmlspecialchars($haystack, ENT_QUOTES, 'UTF-8') ?>" data-filename="<?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?>">
                        <td class="col-no"><?= $n + 1 ?></td>
                        <td><?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="col-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="content col-content"
                            data-folder="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>"
                            data-file="<?= htmlspecialchars($file,   ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        </td>
                        <td style="text-align:center;">
                            <button class="btn-delete" title="Hapus file" onclick="openDeleteModal(this)">🗑️</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="no-result">Tidak ada baris yang cocok dengan pencarian.</div>
    </div>
<?php endforeach; ?>

<!-- MODAL VIEW/EDIT -->
<div class="modal-backdrop" id="modal">
    <div class="modal">
        <div class="modal-header">
            <strong id="modal-title">Preview</strong>
            <div class="modal-actions">
                <button id="btn-copy" title="Copy isi file">📋</button>
                <button id="btn-edit" title="Edit file">✏️</button>
                <button class="modal-close" id="modal-close" title="Tutup">&times;</button>
            </div>
        </div>
        <div class="modal-body" id="modal-body">
            <div class="content-view">Memuat…</div>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH -->
<div class="modal-backdrop" id="modal-add">
    <div class="modal" style="max-width: 600px;">
        <div class="modal-header">
            <strong>Tambah File Baru</strong>
            <button class="modal-close" onclick="closeAddModal()" title="Tutup">&times;</button>
        </div>
        <div class="modal-body" style="display:block;">
            <div class="form-group">
                <label>Nama File</label>
                <input type="text" id="add-filename" placeholder="contoh: soal_baru.txt" autocomplete="off">
            </div>
            <div class="form-group" style="height: 250px;">
                <label>Isi File</label>
                <textarea id="add-content" style="flex:1; height:100%;" placeholder="{&#10;  &quot;title&quot;: &quot;Judul&quot;&#10;}"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" onclick="closeAddModal()">Batal</button>
            <button class="btn-primary" id="btn-save-add" onclick="saveNewFile()">Simpan</button>
        </div>
    </div>
</div>

<!-- MODAL HAPUS -->
<div class="modal-backdrop" id="modal-delete">
    <div class="modal" style="max-width: 450px;">
        <div class="modal-header" style="border-bottom:none;">
            <strong>Konfirmasi Hapus</strong>
            <button class="modal-close" onclick="closeDeleteModal()" title="Tutup">&times;</button>
        </div>
        <div class="modal-body" style="display:block; padding-top: 0;">
            <p style="font-family: system-ui; margin-top:0;">Ketik nama file <strong id="del-filename-label" style="color:#d00;"></strong> untuk mengonfirmasi penghapusan:</p>
            <input type="text" id="del-confirm-input" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;" autocomplete="off">
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" onclick="closeDeleteModal()">Batal</button>
            <button class="btn-danger" id="btn-confirm-del" disabled onclick="executeDelete()">Hapus Permanen</button>
        </div>
    </div>
</div>

<script>
/* ==== Tab switching ==== */
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById(btn.dataset.target).classList.add('active');
    });
});

/* ==== Helper Renumber ==== */
function renumberRows(panel) {
    const rows = panel.querySelectorAll('tbody tr');
    rows.forEach((row, i) => {
        row.querySelector('.col-no').textContent = i + 1;
    });
}

/* ==== Modal View/Edit ==== */
const modal      = document.getElementById('modal');
const modalBody  = document.getElementById('modal-body');
const modalTitle = document.getElementById('modal-title');
const btnEdit    = document.getElementById('btn-edit');

let currentFolder = '';
let currentFile = '';
let currentContent = '';
let isEditing = false;
let currentTr = null;

document.getElementById('modal-close').addEventListener('click', () => {
    if (isEditing && !confirm('Ada perubahan yang belum disimpan. Yakin ingin menutup?')) return;
    isEditing = false;
    btnEdit.textContent = '✏️';
    btnEdit.title = 'Edit file';
    modal.classList.remove('show');
});

modal.addEventListener('click', e => { if (e.target === modal) document.getElementById('modal-close').click(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('show')) document.getElementById('modal-close').click(); });

document.getElementById('btn-copy').addEventListener('click', async () => {
    let textToCopy = isEditing ? document.getElementById('edit-textarea').value : currentContent;
    if (!textToCopy) return;
    try {
        await navigator.clipboard.writeText(textToCopy);
        const btn = document.getElementById('btn-copy');
        const oldText = btn.textContent;
        btn.textContent = '✅';
        setTimeout(() => btn.textContent = oldText, 1500);
    } catch (err) { alert('Gagal copy ke clipboard: ' + err); }
});

btnEdit.addEventListener('click', () => { if (isEditing) saveFile(); else enterEditMode(); });

function enterEditMode() {
    isEditing = true;
    btnEdit.textContent = '💾';
    btnEdit.title = 'Simpan';
    modalBody.innerHTML = '';
    const textarea = document.createElement('textarea');
    textarea.id = 'edit-textarea';
    textarea.value = currentContent;
    modalBody.appendChild(textarea);
}

function exitEditMode() {
    isEditing = false;
    btnEdit.textContent = '✏️';
    btnEdit.title = 'Edit file';
    modalBody.innerHTML = '<div class="content-view"></div>';
    modalBody.querySelector('.content-view').textContent = currentContent;
}

function saveFile() {
    const content = document.getElementById('edit-textarea').value;
    btnEdit.disabled = true;
    btnEdit.textContent = '⏳';
    
    const formData = new URLSearchParams({ action: 'save', folder: currentFolder, file: currentFile, content: content });
    
    fetch(window.location.pathname, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: formData.toString() })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            currentContent = content;
            exitEditMode();
            if (currentTr) {
                currentTr.dataset.search = data.search;
                currentTr.querySelector('.col-title').textContent = data.title;
                currentTr.querySelector('.col-content').textContent = data.preview;
            }
        } else { alert('Gagal: ' + data.message); btnEdit.disabled = false; btnEdit.textContent = '💾'; }
    })
    .catch(err => { alert('Error: ' + err); btnEdit.disabled = false; btnEdit.textContent = '💾'; })
    .finally(() => { btnEdit.disabled = false; });
}

document.querySelectorAll('td.content').forEach(td => {
    td.addEventListener('click', async () => {
        currentFolder = td.dataset.folder;
        currentFile   = td.dataset.file;
        currentTr     = td.closest('tr');
        
        isEditing = false;
        btnEdit.textContent = '✏️';
        btnEdit.disabled = false;
        
        modalTitle.textContent = currentFolder + ' / ' + currentFile;
        modalBody.innerHTML = '<div class="content-view">Memuat…</div>';
        modal.classList.add('show');

        try {
            const url = '?action=file&folder=' + encodeURIComponent(currentFolder) + '&file=' + encodeURIComponent(currentFile);
            const res  = await fetch(url);
            const text = await res.text();
            if (res.ok) {
                currentContent = text;
                modalBody.querySelector('.content-view').textContent = text;
            } else {
                modalBody.querySelector('.content-view').textContent = 'Gagal: ' + text;
            }
        } catch (err) {
            modalBody.querySelector('.content-view').textContent = 'Error: ' + err;
        }
    });
});

/* ==== Search ==== */
document.querySelectorAll('.search-box').forEach(box => {
    box.addEventListener('input', () => {
        const q = box.value.trim().toLowerCase();
        const panel = box.closest('.tab-panel');
        const rows = panel.querySelectorAll('tbody tr');
        let visible = 0;

        rows.forEach(tr => {
            const ok = q === '' || (tr.dataset.search || '').indexOf(q) !== -1;
            tr.style.display = ok ? '' : 'none';
            if (ok) visible++;
        });
        
        const noRes = panel.querySelector('.no-result');
        const emptyEl = panel.querySelector('.empty');
        if (noRes) noRes.style.display = (visible === 0 && rows.length > 0) ? 'block' : 'none';
        if (emptyEl) emptyEl.style.display = (rows.length === 0) ? 'block' : 'none';
    });
});

/* ==== MODAL TAMBAH ==== */
let addTargetFolder = '';

function openAddModal(folder) {
    addTargetFolder = folder;
    document.getElementById('add-filename').value = '';
    document.getElementById('add-content').value = '';
    document.getElementById('modal-add').classList.add('show');
}

function closeAddModal() {
    document.getElementById('modal-add').classList.remove('show');
}

function saveNewFile() {
    const filename = document.getElementById('add-filename').value.trim();
    const content  = document.getElementById('add-content').value;
    if (!filename) { alert('Nama file wajib diisi.'); return; }

    const btn = document.getElementById('btn-save-add');
    btn.disabled = true;
    btn.textContent = 'Menyimpan...';

    const formData = new URLSearchParams({ action: 'add', folder: addTargetFolder, filename: filename, content: content });

    fetch(window.location.pathname, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: formData.toString() })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            closeAddModal();
            const panel = document.querySelector(`.tab-panel[data-folder="${addTargetFolder}"]`);
            const tbody = panel.querySelector('tbody');
            
            const tr = document.createElement('tr');
            tr.dataset.search = data.search;
            tr.dataset.filename = data.filename;
            tr.innerHTML = `
                <td class="col-no"></td>
                <td>${data.filename}</td>
                <td class="col-title">${data.title}</td>
                <td class="content col-content" data-folder="${addTargetFolder}" data-file="${data.filename}">${data.preview}</td>
                <td style="text-align:center;">
                    <button class="btn-delete" title="Hapus file" onclick="openDeleteModal(this)">🗑️</button>
                </td>
            `;
            
            // Event listener untuk row yang baru dibuat
            const tdContent = tr.querySelector('.col-content');
            tdContent.addEventListener('click', async () => {
                currentFolder = addTargetFolder;
                currentFile   = data.filename;
                currentTr     = tr;
                isEditing = false;
                btnEdit.textContent = '✏️';
                btnEdit.disabled = false;
                modalTitle.textContent = currentFolder + ' / ' + currentFile;
                modalBody.innerHTML = '<div class="content-view">Memuat…</div>';
                modal.classList.add('show');
                try {
                    const res = await fetch('?action=file&folder=' + encodeURIComponent(currentFolder) + '&file=' + encodeURIComponent(currentFile));
                    const text = await res.text();
                    currentContent = text;
                    modalBody.querySelector('.content-view').textContent = text;
                } catch (err) { modalBody.querySelector('.content-view').textContent = 'Error: ' + err; }
            });

            tbody.appendChild(tr);
            renumberRows(panel);
            
            panel.querySelector('.empty').style.display = 'none';
            panel.querySelector('table').style.display = 'table';
        } else {
            alert('Gagal: ' + data.message);
        }
    })
    .catch(err => alert('Error: ' + err))
    .finally(() => {
        btn.disabled = false;
        btn.textContent = 'Simpan';
    });
}

/* ==== MODAL HAPUS ==== */
let delTargetFolder = '';
let delTargetFile = '';
let delTargetTr = null;

function openDeleteModal(btn) {
    const tr = btn.closest('tr');
    delTargetTr = tr;
    delTargetFile = tr.dataset.filename;
    delTargetFolder = tr.querySelector('.col-content').dataset.folder;

    document.getElementById('del-filename-label').textContent = delTargetFile;
    const input = document.getElementById('del-confirm-input');
    input.value = '';
    
    const confirmBtn = document.getElementById('btn-confirm-del');
    confirmBtn.disabled = true;
    
    input.oninput = function() {
        confirmBtn.disabled = (input.value !== delTargetFile);
    };
    
    document.getElementById('modal-delete').classList.add('show');
    setTimeout(() => input.focus(), 100);
}

function closeDeleteModal() {
    document.getElementById('modal-delete').classList.remove('show');
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && document.getElementById('modal-delete').classList.contains('show')) {
        closeDeleteModal();
    }
});

function executeDelete() {
    const btn = document.getElementById('btn-confirm-del');
    btn.disabled = true;
    btn.textContent = 'Menghapus...';

    const formData = new URLSearchParams({ action: 'delete', folder: delTargetFolder, file: delTargetFile });

    fetch(window.location.pathname, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: formData.toString() })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            closeDeleteModal();
            const panel = delTargetTr.closest('.tab-panel');
            delTargetTr.remove();
            renumberRows(panel);
            
            if (panel.querySelectorAll('tbody tr').length === 0) {
                panel.querySelector('table').style.display = 'none';
                panel.querySelector('.empty').style.display = 'block';
            }
        } else {
            alert('Gagal: ' + data.message);
            btn.disabled = false;
            btn.textContent = 'Hapus Permanen';
        }
    })
    .catch(err => {
        alert('Error: ' + err);
        btn.disabled = false;
        btn.textContent = 'Hapus Permanen';
    });
}
</script>
</body>
</html>