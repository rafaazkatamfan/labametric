<?php
// buku_catatan.php — Catatan perusahaan: daftar di kiri, lembar editor di kanan.
// Isi disimpan otomatis sebagai HTML yang sudah disanitasi (lihat includes/catatan.php).
require_once __DIR__ . '/../auth_check.php';
require_once __DIR__ . '/../includes/catatan.php';

$id_prs  = (int)$user_perusahaan_id;
$id_user = (int)$current_user['id_users'];

// ─── 1. Hapus catatan (POST + CSRF, konfirmasi di sisi klien) ────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete_note'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        header('Location: buku_catatan.php');
        exit;
    }

    $id_del = (int)($_POST['id_catatan'] ?? 0);
    $stmt_d = mysqli_prepare($koneksi, "DELETE FROM catatan WHERE id_catatan = ? AND id_perusahaan = ?");
    mysqli_stmt_bind_param($stmt_d, "ii", $id_del, $id_prs);
    if (mysqli_stmt_execute($stmt_d) && mysqli_stmt_affected_rows($stmt_d) > 0) {
        setFlash('success', 'Catatan berhasil dihapus.');
    } else {
        setFlash('error', 'Catatan tidak ditemukan atau sudah dihapus.');
    }
    mysqli_stmt_close($stmt_d);

    header('Location: buku_catatan.php');
    exit;
}

// ─── 2. Simpan otomatis (AJAX, balas JSON) ───────────────────────────────────
// id_catatan kosong = buat baru. Judul selalu diturunkan dari blok pertama isi.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save_note'])) {
    header('Content-Type: application/json; charset=utf-8');

    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        echo json_encode(['ok' => false, 'error' => 'csrf']);
        exit;
    }

    $isi_mentah = (string)($_POST['isi'] ?? '');
    if (strlen($isi_mentah) > 300000) {
        echo json_encode(['ok' => false, 'error' => 'too_long']);
        exit;
    }

    $isi      = catatanSanitizeHtml($isi_mentah);
    $judul    = catatanJudulDariHtml($isi);
    $id_catatan = (int)($_POST['id_catatan'] ?? 0);
    $saved_at   = date('H.i');
    $updated_at = date('Y-m-d H:i:s');

    if ($id_catatan > 0) {
        $stmt_up = mysqli_prepare($koneksi, "
            UPDATE catatan SET judul = ?, isi = ?
            WHERE id_catatan = ? AND id_perusahaan = ?
        ");
        mysqli_stmt_bind_param($stmt_up, "ssii", $judul, $isi, $id_catatan, $id_prs);
        $ok = mysqli_stmt_execute($stmt_up);
        mysqli_stmt_close($stmt_up);

        echo json_encode([
            'ok'         => $ok,
            'judul'      => $judul,
            'isi'        => $isi,
            'saved_at'   => $saved_at,
            'updated_at' => $updated_at,
        ]);
        exit;
    }

    // Catatan baru tanpa teks: tidak ada yang perlu disimpan.
    if (catatanKosong($isi)) {
        echo json_encode(['ok' => true, 'saved_at' => null, 'updated_at' => $updated_at]);
        exit;
    }

    $stmt_ins = mysqli_prepare($koneksi, "
        INSERT INTO catatan (id_perusahaan, judul, isi, kategori, pin, created_by)
        VALUES (?, ?, ?, 'Umum', 0, ?)
    ");
    mysqli_stmt_bind_param($stmt_ins, "issi", $id_prs, $judul, $isi, $id_user);
    $ok = mysqli_stmt_execute($stmt_ins);
    $new_id = $ok ? (int)mysqli_insert_id($koneksi) : 0;
    mysqli_stmt_close($stmt_ins);

    echo json_encode([
        'ok'         => $ok,
        'id'         => $new_id,
        'judul'      => $judul,
        'isi'        => $isi,
        'saved_at'   => $saved_at,
        'updated_at' => $updated_at,
    ]);
    exit;
}

// ─── 3. Daftar catatan perusahaan ────────────────────────────────────────────
$stmt_list = mysqli_prepare($koneksi, "
    SELECT c.id_catatan, c.judul, c.isi, c.pin, c.updated_at,
           u.nama_lengkap AS penulis_nama, u.username AS penulis_username
    FROM catatan c
    LEFT JOIN users u ON c.created_by = u.id_users
    WHERE c.id_perusahaan = ?
    ORDER BY c.pin DESC, c.updated_at DESC
");
mysqli_stmt_bind_param($stmt_list, "i", $id_prs);
mysqli_stmt_execute($stmt_list);
$res_notes = mysqli_stmt_get_result($stmt_list);

$daftar_catatan = [];
while ($n = mysqli_fetch_assoc($res_notes)) {
    $daftar_catatan[] = [
        'id_catatan' => (int)$n['id_catatan'],
        'judul'      => $n['judul'] !== '' ? $n['judul'] : 'Tanpa judul',
        'isi_html'   => catatanIsiHtml((string)$n['isi']),
        'pin'        => (int)$n['pin'],
        'updated_at' => $n['updated_at'],
        'penulis'    => $n['penulis_nama'] ?: ($n['penulis_username'] ?: 'Tim'),
    ];
}
mysqli_stmt_close($stmt_list);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Catatan — LabaMetric</title>
  <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<div class="app-container">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <div class="main-wrapper">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <main class="page-container">
      <?php include __DIR__ . '/../includes/flash.php'; ?>

      <h1 class="note-sr">Catatan</h1>

      <div class="note-app">
        <!-- Daftar catatan -->
        <aside class="note-list" aria-label="Daftar catatan">
          <div class="note-list-head">
            <button type="button" class="btn btn-primary btn-sm" id="btnNewNote">
              <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"></path>
              </svg>
              <span>Baru</span>
            </button>
            <span class="note-count"><b id="noteCount"><?= count($daftar_catatan) ?></b> catatan</span>
          </div>
          <div class="note-list-body" id="noteList"></div>
        </aside>

        <!-- Lembar editor -->
        <section class="note-editor" aria-label="Editor catatan">
          <div class="note-toolbar" role="toolbar" aria-label="Format catatan">
            <div class="note-tool-group">
              <button type="button" class="note-tool" data-cmd="bold" aria-label="Tebal" aria-pressed="false" title="Tebal">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M7 5h6a3.5 3.5 0 010 7H7zM7 12h7a3.5 3.5 0 010 7H7z"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-cmd="italic" aria-label="Miring" aria-pressed="false" title="Miring">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M19 4h-9M14 20H5M15 4L9 20"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-cmd="underline" aria-label="Garis bawah" aria-pressed="false" title="Garis bawah">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 4v6a6 6 0 0012 0V4M5 20h14"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-cmd="strikeThrough" aria-label="Coret" aria-pressed="false" title="Coret">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M16 4H9a3 3 0 00-2.83 4M14 12a4 4 0 010 8H6M4 12h16"></path>
                </svg>
              </button>
            </div>

            <span class="note-tool-sep" aria-hidden="true"></span>

            <div class="note-tool-group">
              <button type="button" class="note-tool" data-cmd="justifyLeft" aria-label="Rata kiri" aria-pressed="false" title="Rata kiri">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h14"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-cmd="justifyCenter" aria-label="Rata tengah" aria-pressed="false" title="Rata tengah">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M7 12h10M5 18h14"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-cmd="justifyRight" aria-label="Rata kanan" aria-pressed="false" title="Rata kanan">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M10 12h10M6 18h14"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-cmd="justifyFull" aria-label="Rata kiri kanan" aria-pressed="false" title="Rata kiri kanan">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
              </button>
            </div>

            <span class="note-tool-sep" aria-hidden="true"></span>

            <div class="note-tool-group">
              <button type="button" class="note-tool" data-cmd="insertUnorderedList" aria-label="Daftar butir" aria-pressed="false" title="Daftar butir">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-cmd="insertOrderedList" aria-label="Daftar bernomor" aria-pressed="false" title="Daftar bernomor">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M10 6h11M10 12h11M10 18h11M4 6h1v4M4 10h2M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"></path>
                </svg>
              </button>
              <button type="button" class="note-tool" data-block="pre" aria-label="Blok kode" aria-pressed="false" title="Blok kode">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M16 18l6-6-6-6M8 6l-6 6 6 6"></path>
                </svg>
              </button>
            </div>

            <div class="note-toolbar-end">
              <span class="note-status" id="noteStatus" role="status" aria-live="polite">Tersimpan</span>
              <form method="post" id="noteDeleteForm" class="note-delete-form">
                <?= csrfField() ?>
                <input type="hidden" name="action_delete_note" value="1">
                <input type="hidden" name="id_catatan" id="noteDeleteId" value="">
                <button type="submit" class="note-tool note-tool-danger" id="noteDeleteBtn" aria-label="Hapus catatan" title="Hapus catatan" disabled>
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                  </svg>
                </button>
              </form>
            </div>
          </div>

          <div class="note-canvas" id="noteCanvas">
            <div class="note-hint" id="noteHint" aria-hidden="true">
             
            </div>
            <div class="note-body" id="noteBody" contenteditable="true" role="textbox"
                 aria-multiline="true" aria-label="Isi catatan" spellcheck="true"></div>
          </div>
        </section>
      </div>

    </main>
  </div>
</div>

<script>
const CSRF_TOKEN = <?= json_encode(generateCsrfToken()) ?>;
const PENULIS = <?= json_encode($current_user['nama_lengkap'] ?? 'Tim', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const NOTES = <?= json_encode($daftar_catatan, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

const bodyEl = document.getElementById('noteBody');
const canvasEl = document.getElementById('noteCanvas');
const listEl = document.getElementById('noteList');
const countEl = document.getElementById('noteCount');
const statusEl = document.getElementById('noteStatus');
const deleteBtn = document.getElementById('noteDeleteBtn');
const deleteForm = document.getElementById('noteDeleteForm');
const deleteId = document.getElementById('noteDeleteId');
const toolButtons = Array.prototype.slice.call(document.querySelectorAll('.note-tool[data-cmd]'));
const blockButton = document.querySelector('.note-tool[data-block]');

let activeId = NOTES.length ? NOTES[0].id_catatan : null;
let saveTimer = null;
let saving = false;
let dirty = false;
let savedRange = null;

const BULAN_PENDEK = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

function duaDigit(angka) {
  return String(angka).padStart(2, '0');
}

function waktuPendek(dt) {
  const d = new Date((dt || '').replace(' ', 'T'));
  if (isNaN(d.getTime())) return '';
  return d.getDate() + ' ' + BULAN_PENDEK[d.getMonth()] + ' · ' + duaDigit(d.getHours()) + '.' + duaDigit(d.getMinutes());
}

function jamSekarang() {
  const d = new Date();
  return duaDigit(d.getHours()) + '.' + duaDigit(d.getMinutes());
}

function setStatus(teks, state) {
  statusEl.textContent = teks;
  if (state) {
    statusEl.setAttribute('data-state', state);
  } else {
    statusEl.removeAttribute('data-state');
  }
}

function sinkronKosong() {
  const adaBlok = bodyEl.querySelector('ul, ol, pre, blockquote');
  const kosong = bodyEl.textContent.trim() === '' && !adaBlok;
  canvasEl.classList.toggle('is-empty', kosong);
}

function sinkronHapus() {
  const aktif = NOTES.find(function (x) { return String(x.id_catatan) === String(activeId); });
  deleteBtn.disabled = !aktif;
  deleteId.value = aktif ? aktif.id_catatan : '';
  deleteBtn.title = aktif ? 'Hapus "' + (aktif.judul || 'Tanpa judul') + '"' : 'Hapus catatan';
}

function renderList() {
  listEl.innerHTML = '';
  countEl.textContent = NOTES.length;

  if (!NOTES.length) {
    const box = document.createElement('div');
    box.className = 'note-empty';
    const teks = document.createElement('p');
    teks.textContent = 'Belum ada catatan.';
    const aksi = document.createElement('button');
    aksi.type = 'button';
    aksi.className = 'note-empty-btn';
    aksi.textContent = 'Buat catatan pertama';
    aksi.addEventListener('click', catatanBaru);
    box.appendChild(teks);
    box.appendChild(aksi);
    listEl.appendChild(box);
    sinkronHapus();
    return;
  }

  NOTES.forEach(function (n) {
    const aktif = String(n.id_catatan) === String(activeId);
    const item = document.createElement('button');
    item.type = 'button';
    item.className = 'note-item' + (aktif ? ' is-active' : '');
    item.title = n.judul || 'Tanpa judul';
    if (aktif) item.setAttribute('aria-current', 'true');

    const judul = document.createElement('b');
    judul.textContent = n.judul || 'Tanpa judul';

    const meta = document.createElement('i');
    meta.textContent = waktuPendek(n.updated_at) + (n.penulis ? ' · ' + n.penulis : '');

    item.appendChild(judul);
    item.appendChild(meta);
    item.addEventListener('click', function () { pilihCatatan(n.id_catatan); });
    listEl.appendChild(item);
  });

  sinkronHapus();
}

function tampilkanCatatan(id) {
  const n = NOTES.find(function (x) { return String(x.id_catatan) === String(id); });
  bodyEl.innerHTML = n ? (n.isi_html || '') : '';
  savedRange = null;
  sinkronKosong();
  renderList();
  updateToolbar();
}

async function pilihCatatan(id) {
  if (String(id) === String(activeId)) return;
  if (dirty) await doSave();
  activeId = id;
  tampilkanCatatan(id);
  setStatus('Tersimpan');
}

// ─── Autosave ────────────────────────────────────────────────────────────────
function scheduleSave() {
  dirty = true;
  setStatus('Belum tersimpan…', 'saving');
  clearTimeout(saveTimer);
  saveTimer = setTimeout(doSave, 900);
}

async function doSave() {
  const snapshot = bodyEl.innerHTML;
  const targetId = activeId;
  const kosong = bodyEl.textContent.trim() === '' && !bodyEl.querySelector('ul, ol, pre, blockquote');

  if (!targetId && kosong) {
    dirty = false;
    setStatus('Mulai menulis');
    return;
  }

  if (saving) return;

  saving = true;
  setStatus('Menyimpan…', 'saving');

  const fd = new FormData();
  fd.append('csrf_token', CSRF_TOKEN);
  fd.append('action_save_note', '1');
  fd.append('isi', snapshot);
  if (targetId) fd.append('id_catatan', targetId);

  try {
    const res = await fetch('buku_catatan.php', {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    });
    const data = await res.json();

    if (!data.ok) {
      setStatus(
        data.error === 'csrf' ? 'Sesi kedaluwarsa — muat ulang halaman' :
        data.error === 'too_long' ? 'Catatan terlalu panjang' : 'Gagal menyimpan',
        'error'
      );
      dirty = true;
      saving = false;
      return;
    }

    if (!targetId && data.id) {
      NOTES.unshift({
        id_catatan: data.id,
        judul: data.judul || 'Tanpa judul',
        isi_html: data.isi || snapshot,
        pin: 0,
        updated_at: data.updated_at,
        penulis: PENULIS
      });
      if (activeId === null && bodyEl.innerHTML === snapshot) {
        activeId = data.id;
      }
    } else if (targetId) {
      const n = NOTES.find(function (x) { return String(x.id_catatan) === String(targetId); });
      if (n) {
        n.judul = data.judul || 'Tanpa judul';
        n.isi_html = data.isi || snapshot;
        n.updated_at = data.updated_at;
      }
    }

    renderList();
    setStatus('Tersimpan ' + (data.saved_at || jamSekarang()));

    dirty = bodyEl.innerHTML !== snapshot;
    if (dirty) scheduleSave();
  } catch (e) {
    setStatus('Gagal menyimpan — periksa koneksi', 'error');
    dirty = true;
  }

  saving = false;
}

// ─── Toolbar format ──────────────────────────────────────────────────────────
function simpanSeleksi() {
  const sel = window.getSelection();
  if (!sel || sel.rangeCount === 0) return;
  const range = sel.getRangeAt(0);
  if (bodyEl.contains(range.commonAncestorContainer)) {
    savedRange = range.cloneRange();
  }
}

function pulihkanSeleksi() {
  if (!savedRange) return;
  const sel = window.getSelection();
  sel.removeAllRanges();
  sel.addRange(savedRange);
}

function updateToolbar() {
  toolButtons.forEach(function (btn) {
    let aktif = false;
    try {
      aktif = document.queryCommandState(btn.getAttribute('data-cmd'));
    } catch (e) {
      aktif = false;
    }
    btn.setAttribute('aria-pressed', aktif ? 'true' : 'false');
  });

  if (blockButton) {
    let pre = false;
    try {
      pre = String(document.queryCommandValue('formatBlock')).toLowerCase().replace(/[<>]/g, '') === 'pre';
    } catch (e) {
      pre = false;
    }
    blockButton.setAttribute('aria-pressed', pre ? 'true' : 'false');
  }
}

toolButtons.forEach(function (btn) {
  btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
  btn.addEventListener('click', function () {
    pulihkanSeleksi();
    bodyEl.focus();
    try { document.execCommand('styleWithCSS', false, false); } catch (e) {}
    document.execCommand(btn.getAttribute('data-cmd'), false, null);
    simpanSeleksi();
    updateToolbar();
    scheduleSave();
  });
});

if (blockButton) {
  blockButton.addEventListener('mousedown', function (e) { e.preventDefault(); });
  blockButton.addEventListener('click', function () {
    pulihkanSeleksi();
    bodyEl.focus();
    let blok = '';
    try {
      blok = String(document.queryCommandValue('formatBlock')).toLowerCase().replace(/[<>]/g, '');
    } catch (e) {
      blok = '';
    }
    document.execCommand('formatBlock', false, blok === 'pre' ? 'p' : 'pre');
    simpanSeleksi();
    updateToolbar();
    scheduleSave();
  });
}

document.addEventListener('selectionchange', function () {
  const sel = window.getSelection();
  if (!sel || sel.rangeCount === 0) return;
  if (bodyEl.contains(sel.getRangeAt(0).commonAncestorContainer)) {
    simpanSeleksi();
    updateToolbar();
  }
});

// Tempel sebagai teks polos agar HTML asing tidak masuk ke catatan.
bodyEl.addEventListener('paste', function (e) {
  e.preventDefault();
  const data = e.clipboardData || window.clipboardData;
  const teks = data ? data.getData('text/plain') : '';
  document.execCommand('insertText', false, teks);
});

bodyEl.addEventListener('input', function () {
  sinkronKosong();
  scheduleSave();
});

// ─── Aksi catatan ────────────────────────────────────────────────────────────
async function catatanBaru() {
  if (dirty) await doSave();
  activeId = null;
  bodyEl.innerHTML = '';
  savedRange = null;
  sinkronKosong();
  renderList();
  setStatus('Catatan baru');
  bodyEl.focus();
}

document.getElementById('btnNewNote').addEventListener('click', catatanBaru);

deleteForm.addEventListener('submit', function (e) {
  const n = NOTES.find(function (x) { return String(x.id_catatan) === String(activeId); });
  if (!n) {
    e.preventDefault();
    return;
  }
  if (!window.confirm('Hapus catatan "' + (n.judul || 'Tanpa judul') + '"?')) {
    e.preventDefault();
  }
});

// Ctrl/Cmd + S menyimpan langsung tanpa menunggu jeda.
document.addEventListener('keydown', function (e) {
  if ((e.ctrlKey || e.metaKey) && String(e.key).toLowerCase() === 's') {
    e.preventDefault();
    clearTimeout(saveTimer);
    doSave();
  }
});

// Kirim perubahan terakhir saat pengguna meninggalkan halaman.
window.addEventListener('beforeunload', function () {
  if (!dirty) return;
  if (!navigator.sendBeacon) return;

  const fd = new FormData();
  fd.append('csrf_token', CSRF_TOKEN);
  fd.append('action_save_note', '1');
  fd.append('isi', bodyEl.innerHTML);
  if (activeId) fd.append('id_catatan', activeId);
  navigator.sendBeacon('buku_catatan.php', fd);
});

// ─── Kondisi awal ────────────────────────────────────────────────────────────
try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}

if (NOTES.length) {
  activeId = NOTES[0].id_catatan;
  tampilkanCatatan(activeId);
} else {
  activeId = null;
  bodyEl.innerHTML = '';
  sinkronKosong();
  renderList();
}

updateToolbar();
setStatus('Tersimpan');
</script>
</body>
</html>
