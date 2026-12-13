<?php
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/_content_defs.php';

$entities = content_entities();
$tab = $_GET['tab'] ?? 'portfolio';
if (!is_string($tab) || !isset($entities[$tab])) $tab = 'portfolio';
$ent = $entities[$tab];

$rows = [];
$sectors = $stages = [];
$loadError = '';
try {
    $sectors = $pdo->query("SELECT sector_id, sector_name FROM Sector ORDER BY sector_name")->fetchAll();
    $stages  = $pdo->query("SELECT stage_id, stage_name FROM Stage ORDER BY stage_name")->fetchAll();
    $table = $ent['table'];
    if ($tab === 'portfolio') {
        $sql = "SELECT p.*, sec.sector_name, st.stage_name FROM Portfolio_Company p
                LEFT JOIN Sector sec ON sec.sector_id = p.sector_id
                LEFT JOIN Stage st ON st.stage_id = p.stage_id ORDER BY p.sort_order, p.name";
    } else {
        $sql = "SELECT * FROM `$table` ORDER BY " . $ent['order'];
    }
    $rows = $pdo->query($sql)->fetchAll();
} catch (Throwable $e) {
    error_log('admin/content.php error: ' . $e->getMessage());
    $loadError = 'Content could not be loaded. Has schema.sql (Version 2) been applied?';
}

// Data for the edit dialog, keyed by primary key
$rowData = [];
foreach ($rows as $r) {
    $rowData[(int)$r[$ent['pk']]] = $r;
}
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="csrf-token" content="<?= h($_SESSION['csrf_token']) ?>" />
  <title>Content — Noesis Ventures Admin</title>
  <link rel="stylesheet" href="admin.css" />
</head>
<body>
<?php admin_nav('content'); ?>

<nav class="adm-tabs">
  <?php foreach ($entities as $key => $e): ?>
    <a href="?tab=<?= h($key) ?>" class="adm-tab <?= $tab === $key ? 'active' : '' ?>"><?= h($e['label']) ?></a>
  <?php endforeach; ?>
</nav>

<main class="adm-main">
  <div class="section-header">
    <div class="section-title"><?= h($ent['label']) ?> <span class="section-count"><?= count($rows) ?> total</span></div>
    <button class="btn-add" onclick="openForm(0)">+ Add <?= h($ent['singular']) ?></button>
  </div>

  <?php if ($loadError): ?>
    <div class="card" style="margin-bottom:16px;border-color:#f5c6cb;color:#b83232;"><?= h($loadError) ?></div>
  <?php endif; ?>

  <div class="tbl-wrap">
    <table>
      <thead>
        <tr>
          <?php foreach ($ent['list'] as $label): ?><th><?= h($label) ?></th><?php endforeach; ?>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr class="empty-row"><td colspan="<?= count($ent['list']) + 2 ?>">Nothing here yet.</td></tr>
        <?php else: foreach ($rows as $r): $id = (int)$r[$ent['pk']]; ?>
          <tr>
            <?php foreach ($ent['list'] as $col => $label): ?>
              <td><?= ($r[$col] ?? '') === '' || $r[$col] === null ? '<span class="muted">—</span>' : h($r[$col]) ?></td>
            <?php endforeach; ?>
            <td><?= $r['is_published'] ? '<span class="badge badge-green">Published</span>' : '<span class="badge badge-grey">Draft</span>' ?></td>
            <td>
              <div class="actions">
                <button class="btn-edit" onclick="openForm(<?= $id ?>)">Edit</button>
                <button class="btn-toggle" onclick="togglePublish(<?= $id ?>)"><?= $r['is_published'] ? 'Unpublish' : 'Publish' ?></button>
                <button class="btn-delete" onclick="deleteRow(<?= $id ?>)">Delete</button>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</main>

<div id="toast"></div>

<dialog id="dlg">
  <form id="frm" onsubmit="return false;" autocomplete="off">
    <div class="modal-header">
      <span class="modal-title" id="dlgTitle">Add</span>
      <button type="button" class="modal-close" onclick="document.getElementById('dlg').close()" aria-label="Close">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" name="id" id="f_id" />
      <?php
      // Render fields, pairing non-"full" fields two per row.
      $pending = [];
      $flush = function () use (&$pending) {
          if (!$pending) return;
          echo '<div class="form-row">' . implode('', $pending) . '</div>';
          $pending = [];
      };
      foreach ($ent['fields'] as $f) {
          $n = $f['name'];
          $type = $f['type'];
          $html = '<div class="form-group"><label for="f_' . h($n) . '">' . h($f['label']) . (!empty($f['required']) ? ' *' : '') . '</label>';
          if ($type === 'textarea') {
              $html .= '<textarea name="' . h($n) . '" id="f_' . h($n) . '" rows="' . (int)($f['rows'] ?? 5) . '" maxlength="' . (int)$f['max'] . '"></textarea>';
          } elseif ($type === 'sector' || $type === 'stage') {
              $opts = $type === 'sector' ? $sectors : $stages;
              $idc = $type === 'sector' ? 'sector_id' : 'stage_id';
              $nc = $type === 'sector' ? 'sector_name' : 'stage_name';
              $html .= '<select name="' . h($n) . '" id="f_' . h($n) . '"><option value="">— None —</option>';
              foreach ($opts as $o) $html .= '<option value="' . (int)$o[$idc] . '">' . h($o[$nc]) . '</option>';
              $html .= '</select>';
          } else {
              $inType = ['int' => 'number', 'decimal' => 'number', 'datetime' => 'datetime-local', 'url' => 'url'][$type] ?? 'text';
              $attrs = '';
              if (isset($f['max'])) $attrs .= ' maxlength="' . (int)$f['max'] . '"';
              if ($type === 'int') $attrs .= ' step="1" min="' . (int)$f['min'] . '" max="' . (int)$f['maxv'] . '"';
              if ($type === 'decimal') $attrs .= ' step="any" min="' . h($f['min']) . '" max="' . h($f['maxv']) . '"';
              if ($type === 'slug') $attrs .= ' pattern="[a-z0-9\-]*"';
              $html .= '<input type="' . $inType . '" name="' . h($n) . '" id="f_' . h($n) . '"' . $attrs . ' />';
          }
          if (!empty($f['hint'])) $html .= '<span class="hint">' . h($f['hint']) . '</span>';
          $html .= '</div>';

          if (!empty($f['full']) || $type === 'textarea') {
              $flush();
              echo '<div class="form-row full">' . $html . '</div>';
          } else {
              $pending[] = $html;
              if (count($pending) === 2) $flush();
          }
      }
      $flush();
      ?>
      <div class="form-row full">
        <div class="form-group check">
          <input type="checkbox" id="f_is_published" />
          <label for="f_is_published" style="text-transform:none;letter-spacing:0;font-size:0.88rem;">Published (visible on the public site)</label>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-cancel" onclick="document.getElementById('dlg').close()">Cancel</button>
      <button type="button" class="btn-save" id="btnSave" onclick="saveForm()">Save</button>
    </div>
  </form>
</dialog>

<script>
const ENTITY = <?= json_encode($tab, $flags) ?>;
const SINGULAR = <?= json_encode($ent['singular'], $flags) ?>;
const ROWS = <?= json_encode($rowData, $flags) ?>;
const FIELDS = <?= json_encode(array_column($ent['fields'], 'name'), $flags) ?>;
const SLUG_FROM = <?= json_encode($ent['slug_from'], $flags) ?>;

function toast(msg, type = 'success') {
  const el = document.getElementById('toast');
  el.textContent = msg; el.className = type; el.style.display = 'block';
  setTimeout(() => { el.style.display = 'none'; }, 3500);
}

async function post(data) {
  const fd = new FormData();
  fd.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
  fd.append('entity', ENTITY);
  for (const [k, v] of Object.entries(data)) fd.append(k, v ?? '');
  const res = await fetch('content_actions.php', { method: 'POST', body: fd });
  return res.json();
}

function slugify(s) {
  return s.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
}

let slugTouched = false;
function openForm(id) {
  const row = id ? ROWS[id] : null;
  document.getElementById('dlgTitle').textContent = (row ? 'Edit ' : 'Add ') + SINGULAR;
  document.getElementById('f_id').value = id || '';
  FIELDS.forEach(name => {
    const el = document.getElementById('f_' + name);
    if (!el) return;
    let v = row && row[name] != null ? String(row[name]) : '';
    if (!row && name === 'sort_order') v = '0';
    if (el.type === 'datetime-local') {
      if (!row) { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); v = d.toISOString().slice(0, 16); }
      else v = v.replace(' ', 'T').slice(0, 16);
    }
    el.value = v;
  });
  document.getElementById('f_is_published').checked = row ? String(row.is_published) === '1' : true;
  slugTouched = !!row;
  document.getElementById('dlg').showModal();
}

// Auto-generate slug while typing the source field (new records only)
(function () {
  const slugEl = document.getElementById('f_slug');
  if (!slugEl || !SLUG_FROM) return;
  slugEl.addEventListener('input', () => { slugTouched = slugEl.value !== ''; });
  const src = document.getElementById('f_' + SLUG_FROM);
  if (src) src.addEventListener('input', () => { if (!slugTouched) slugEl.value = slugify(src.value).slice(0, slugEl.maxLength > 0 ? slugEl.maxLength : 100); });
})();

async function saveForm() {
  const btn = document.getElementById('btnSave');
  const data = { action: 'save', id: document.getElementById('f_id').value };
  FIELDS.forEach(name => { const el = document.getElementById('f_' + name); if (el) data[name] = el.value; });
  data.is_published = document.getElementById('f_is_published').checked ? '1' : '0';
  btn.disabled = true;
  try {
    const res = await post(data);
    if (res.success) {
      document.getElementById('dlg').close();
      toast(res.message);
      setTimeout(() => location.reload(), 700);
    } else {
      toast(res.message, 'error');
    }
  } catch (e) { toast('Network error. Please try again.', 'error'); }
  btn.disabled = false;
}

async function togglePublish(id) {
  try {
    const res = await post({ action: 'toggle', id });
    if (res.success) location.reload(); else toast(res.message, 'error');
  } catch (e) { toast('Network error. Please try again.', 'error'); }
}

async function deleteRow(id) {
  if (!confirm('Delete this ' + SINGULAR + '? This cannot be undone.')) return;
  try {
    const res = await post({ action: 'delete', id });
    if (res.success) location.reload(); else toast(res.message, 'error');
  } catch (e) { toast('Network error. Please try again.', 'error'); }
}
</script>
</body>
</html>
