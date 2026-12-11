<?php
// chat.php - one-to-one text chat between the allowed roles (see includes/chat.php)
// DBMS concepts: derived table + JOIN to get the LAST message of every conversation,
// GROUP BY for unread counts, one table (Messages) with two foreign keys to Users.
require_once __DIR__ . '/includes/chat.php';
$me  = require_login();
$uid = (int)$me['user_id'];

$withId = (int)($_GET['with'] ?? 0);
$notInstalled = false;
$contacts = []; $active = null; $thread = []; $lastId = 0; $lastMsg = []; $unread = [];

try {
    $contacts = chat_contacts($pdo, $me);
    foreach ($contacts as $c) { if ((int)$c['user_id'] === $withId) { $active = $c; } }
    if ($withId > 0 && !$active) {
        flash('danger', 'You are not allowed to chat with that user.');
        redirect('/chat.php');
    }

    if ($active) {   // opening a conversation = reading it
        $pdo->prepare('UPDATE Messages SET is_read = 1 WHERE receiver_id = ? AND sender_id = ? AND is_read = 0')->execute([$uid, $withId]);
        $st = $pdo->prepare('SELECT * FROM (SELECT message_id, sender_id, message_text, created_at FROM Messages
                              WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
                              ORDER BY message_id DESC LIMIT 100) t ORDER BY message_id');
        $st->execute([$uid, $withId, $withId, $uid]);
        $thread = $st->fetchAll();
        foreach ($thread as $m) { $lastId = max($lastId, (int)$m['message_id']); }
    }

    // last message of every conversation (derived table joined back to Messages)
    $st = $pdo->prepare("SELECT x.other_id, m.sender_id, m.message_text, m.created_at
        FROM Messages m
        JOIN (SELECT CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END AS other_id, MAX(message_id) AS last_id
              FROM Messages WHERE sender_id = ? OR receiver_id = ? GROUP BY other_id) x ON x.last_id = m.message_id");
    $st->execute([$uid, $uid, $uid]);
    foreach ($st->fetchAll() as $r) { $lastMsg[(int)$r['other_id']] = $r; }

    $st = $pdo->prepare('SELECT sender_id, COUNT(*) AS n FROM Messages WHERE receiver_id = ? AND is_read = 0 GROUP BY sender_id');
    $st->execute([$uid]);
    foreach ($st->fetchAll() as $r) { $unread[(int)$r['sender_id']] = (int)$r['n']; }
} catch (PDOException $ex) {
    if ($ex->getCode() === '42S02') { $notInstalled = true; } else { throw $ex; }
}

// conversations with messages first (newest on top), then the other contacts A-Z
usort($contacts, function ($a, $b) use ($lastMsg) {
    $ta = isset($lastMsg[(int)$a['user_id']]) ? strtotime($lastMsg[(int)$a['user_id']]['created_at']) : 0;
    $tb = isset($lastMsg[(int)$b['user_id']]) ? strtotime($lastMsg[(int)$b['user_id']]['created_at']) : 0;
    return $tb <=> $ta ?: strcasecmp($a['label'], $b['label']);
});

$pageTitle = 'Messages';
require __DIR__ . '/includes/header.php';
?>
<?php if ($notInstalled): ?>
  <div class="alert alert-warning">
    <strong>Chat is not installed yet.</strong> Open <code>http://localhost/food_rescue/database/install_chat.php</code> once, then reload this page.
  </div>
<?php else: ?>
<div id="chatCfg" data-api="<?= BASE_URL ?>/chat_api.php" data-with="<?= $active ? (int)$active['user_id'] : 0 ?>"
     data-csrf="<?= e(csrf_token()) ?>" data-last="<?= (int)$lastId ?>"></div>

<div class="card chat-shell"><div class="row g-0 chat-row">

  <!-- ===== left: people I can talk to ===== -->
  <div class="col-md-4 chat-list <?= $active ? 'd-none d-md-flex' : 'd-flex' ?>">
    <div class="chat-list-head">
      <h5 class="mb-2"><i class="bi bi-chat-dots me-1"></i> Messages</h5>
      <input id="chatSearch" class="form-control form-control-sm" placeholder="Search people...">
    </div>
    <div class="chat-contacts">
      <?php foreach ($contacts as $c):
          $cid = (int)$c['user_id']; $lm = $lastMsg[$cid] ?? null; $un = $unread[$cid] ?? 0;
          if ($active && $cid === (int)$active['user_id']) { $un = 0; } ?>
        <a class="chat-contact <?= ($active && $cid === (int)$active['user_id']) ? 'active' : '' ?>" href="<?= BASE_URL ?>/chat.php?with=<?= $cid ?>"
           data-name="<?= e(mb_strtolower($c['label'] . ' ' . chat_role_name($c['role']))) ?>">
          <div class="chat-avatar role-<?= e($c['role']) ?>"><?= e(mb_strtoupper(mb_substr($c['label'], 0, 1))) ?></div>
          <div class="flex-grow-1 min-w-0">
            <div class="d-flex justify-content-between gap-2">
              <span class="cname"><?= e($c['label']) ?></span>
              <small class="text-muted"><?= $lm ? e(chat_fmt_time($lm['created_at'])) : '' ?></small>
            </div>
            <div class="d-flex justify-content-between gap-2 align-items-center">
              <span class="cpreview"><?= $lm ? e(($lm['sender_id'] == $uid ? 'You: ' : '') . mb_strimwidth($lm['message_text'], 0, 38, '...')) : e(chat_role_name($c['role'])) ?></span>
              <span class="unread-pill" data-unread-for="<?= $cid ?>" style="<?= $un > 0 ? '' : 'display:none' ?>"><?= (int)$un ?></span>
            </div>
          </div>
        </a>
      <?php endforeach; if (!$contacts): ?>
        <div class="p-4 text-muted small">No one to chat with yet.</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ===== right: the conversation ===== -->
  <div class="col-md-8 chat-thread <?= $active ? 'd-flex' : 'd-none d-md-flex' ?> flex-column">
  <?php if ($active): ?>
    <div class="chat-thread-head">
      <a class="btn btn-sm btn-outline-secondary d-md-none" href="<?= BASE_URL ?>/chat.php"><i class="bi bi-arrow-left"></i></a>
      <div class="chat-avatar role-<?= e($active['role']) ?>"><?= e(mb_strtoupper(mb_substr($active['label'], 0, 1))) ?></div>
      <div><div class="fw-semibold"><?= e($active['label']) ?></div><small class="text-muted"><?= e(chat_role_name($active['role'])) ?></small></div>
    </div>
    <div id="msgs" class="chat-msgs">
      <?php foreach ($thread as $m): $mine = ((int)$m['sender_id'] === $uid); ?>
        <div class="msg <?= $mine ? 'mine' : 'theirs' ?>"><div class="bubble"><?= e($m['message_text']) ?></div><div class="meta"><?= e(chat_fmt_time($m['created_at'])) ?></div></div>
      <?php endforeach; ?>
      <?php if (!$thread): ?><div class="chat-empty" id="chatEmpty"><i class="bi bi-chat-heart fs-1"></i><div>Say hello to <?= e($active['label']) ?>.</div></div><?php endif; ?>
    </div>
    <div id="chatErr" class="px-3 pb-1 small text-danger"></div>
    <form id="chatForm" class="chat-form" autocomplete="off">
      <textarea id="chatInput" class="form-control" rows="1" maxlength="1000" placeholder="Type a message... (Enter to send, Shift+Enter for a new line)"></textarea>
      <button class="btn btn-success" id="chatSend" type="submit"><i class="bi bi-send-fill"></i></button>
    </form>
  <?php else: ?>
    <div class="chat-empty"><i class="bi bi-chat-dots fs-1"></i><div class="mt-2">Choose a person on the left to start chatting.</div>
      <small class="d-block mt-2">Text messages only.</small></div>
  <?php endif; ?>
  </div>

</div></div>

<script>
(function () {
  var cfg = document.getElementById('chatCfg');
  var api = cfg.dataset.api, withId = parseInt(cfg.dataset.with || '0', 10), csrf = cfg.dataset.csrf, lastId = parseInt(cfg.dataset.last || '0', 10);
  var box = document.getElementById('msgs');

  // search box (only filters the list in the browser)
  var search = document.getElementById('chatSearch');
  search.addEventListener('input', function () {
    var q = search.value.toLowerCase().trim();
    document.querySelectorAll('.chat-contact').forEach(function (a) { a.style.display = (a.dataset.name.indexOf(q) !== -1) ? '' : 'none'; });
  });

  function scrollBottom() { if (box) { box.scrollTop = box.scrollHeight; } }
  function nearBottom() { return box.scrollHeight - box.scrollTop - box.clientHeight < 120; }

  // text is inserted with textContent, never as HTML, so nobody can inject scripts
  function addMsg(m) {
    var empty = document.getElementById('chatEmpty'); if (empty) { empty.remove(); }
    var wrap = document.createElement('div'); wrap.className = 'msg ' + (m.mine ? 'mine' : 'theirs');
    var b = document.createElement('div'); b.className = 'bubble'; b.textContent = m.text;
    var t = document.createElement('div'); t.className = 'meta'; t.textContent = m.time;
    wrap.appendChild(b); wrap.appendChild(t); box.appendChild(wrap);
    lastId = Math.max(lastId, m.id);
  }

  function fetchNew() {
    if (!withId || document.hidden) { return; }
    fetch(api + '?action=fetch&with=' + withId + '&after=' + lastId, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.messages && d.messages.length) { var stick = nearBottom(); d.messages.forEach(addMsg); if (stick) { scrollBottom(); } }
      }).catch(function () {});
  }

  function summary() {
    if (document.hidden) { return; }
    fetch(api + '?action=summary', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.per) { return; }
        document.querySelectorAll('[data-unread-for]').forEach(function (el) {
          var n = d.per[el.dataset.unreadFor] || 0;
          if (String(el.dataset.unreadFor) === String(withId)) { n = 0; }
          el.textContent = n; el.style.display = n > 0 ? 'inline-block' : 'none';
        });
        var badge = document.getElementById('msgBadge');
        if (badge) { var other = d.total - (d.per[String(withId)] || 0); badge.textContent = other; badge.style.display = other > 0 ? 'inline-block' : 'none'; }
      }).catch(function () {});
  }

  if (withId) {
    scrollBottom();
    var form = document.getElementById('chatForm'), input = document.getElementById('chatInput'), btn = document.getElementById('chatSend'), err = document.getElementById('chatErr');
    function send() {
      var text = input.value.trim(); if (!text) { return; }
      btn.disabled = true; err.textContent = '';
      var fd = new FormData(); fd.append('action', 'send'); fd.append('csrf', csrf); fd.append('to', withId); fd.append('text', text);
      fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          if (res.ok && res.j.message) { addMsg(res.j.message); input.value = ''; scrollBottom(); }
          else { err.textContent = res.j.error || 'Could not send the message.'; }
        })
        .catch(function () { err.textContent = 'Network problem. Please try again.'; })
        .then(function () { btn.disabled = false; input.focus(); });
    }
    form.addEventListener('submit', function (e) { e.preventDefault(); send(); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } });
    setInterval(fetchNew, 3000);
  }
  setInterval(summary, 6000);
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
