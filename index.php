<?php
declare(strict_types=1);
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
if (!empty($_SESSION['user'])) {
    $now = time();
    if ($now - ($_SESSION['last_activity'] ?? 0) > 1800 || $now - ($_SESSION['session_started'] ?? 0) > 28800) {
        $_SESSION = [];
        session_regenerate_id(true);
    } else {
        $_SESSION['last_activity'] = $now;
    }
}
require_once __DIR__ . '/config.php';
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");

function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $url = 'index.php'): never { header('Location: ' . $url); exit; }
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = [$message, $type]; }
function requireLogin(): array
{
    if (empty($_SESSION['user'])) { flash('Please sign in to continue.', 'error'); redirect('index.php?page=login'); }
    return $_SESSION['user'];
}
function isAdmin(array $user): bool { return $user['role_name'] === 'Admin'; }
function isReadOnly(array $user): bool { return $user['role_name'] === 'Read-only'; }
function csrfField(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf'] ?? '') . '">'; }
function checkCsrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Invalid request token.'); }
}
function layout(string $title, callable $content): void
{
    $user = $_SESSION['user'] ?? null;
    $notice = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= e($title) ?> · Helpdesk</title><link rel="stylesheet" href="style.css"></head><body>
    <header class="topbar"><a class="brand" href="index.php">Helpdesk</a><nav><a href="index.php?page=tickets">Tickets</a><?php if ($user && isAdmin($user)): ?><a href="index.php?page=users">Users</a><a href="index.php?page=roles">Roles</a><?php endif; ?><?php if ($user): ?><a href="index.php?page=profile">My account</a><form class="inline" method="post" action="index.php?page=logout"><?= csrfField() ?><button class="nav-button">Sign out</button></form><?php else: ?><a href="index.php?page=login">Sign in</a><a href="index.php?page=signup">Sign up</a><?php endif; ?></nav></header>
    <main class="container"><div class="page-heading"><div><p class="eyebrow">Simple support workspace</p><h1><?= e($title) ?></h1></div><?php if ($user): ?><span class="signed-in"><?= e($user['first_name']) ?> · <?= e($user['role_name']) ?></span><?php endif; ?></div><?php if ($notice): ?><div class="notice <?= e($notice[1]) ?>"><?= e($notice[0]) ?></div><?php endif; ?><?php $content(); ?></main>
    <footer>Helpdesk · PHP and MySQL</footer></body></html><?php
}
function formInput(string $label, string $name, string $value = '', string $type = 'text', bool $required = true): void
{
    ?><label><?= e($label) ?><input name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" <?= $required ? 'required' : '' ?>></label><?php
}
function currentUser(): array
{
    if (empty($_SESSION['user']['id'])) return [];
    $stmt = db()->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
    $stmt->execute([$_SESSION['user']['id']]);
    $user = $stmt->fetch();
    if (!$user) { unset($_SESSION['user']); return []; }
    unset($user['password_hash']);
    $_SESSION['user'] = $user;
    return $user;
}

if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$page = $_GET['page'] ?? 'tickets';
try {
    $user = currentUser();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        switch ($page) {
            case 'signup':
                $first = trim($_POST['first_name'] ?? ''); $last = trim($_POST['last_name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $password = $_POST['password'] ?? '';
                if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) throw new RuntimeException('Enter your name, a valid email, and a password of at least 8 characters.');
                $role = db()->query("SELECT id FROM roles WHERE name = 'User'")->fetchColumn();
                if (!$role) throw new RuntimeException('Roles are not seeded. Run the seed script first.');
                $stmt = db()->prepare('INSERT INTO users (first_name,last_name,email,password_hash,role_id) VALUES (?,?,?,?,?)');
                $stmt->execute([$first,$last,$email,password_hash($password,PASSWORD_BCRYPT),$role]);
                flash('Account created. Sign in to continue.'); redirect('index.php?page=login');
            case 'login':
                $stmt = db()->prepare('SELECT u.*,r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=?'); $stmt->execute([strtolower(trim($_POST['email'] ?? ''))]); $account=$stmt->fetch();
                if (!$account || !password_verify($_POST['password'] ?? '', $account['password_hash'])) throw new RuntimeException('Email or password is incorrect.');
                session_regenerate_id(true); unset($account['password_hash']); $_SESSION['user']=$account; $_SESSION['csrf']=bin2hex(random_bytes(32)); $_SESSION['session_started']=time(); $_SESSION['last_activity']=time(); flash('Welcome back.'); redirect('index.php');
            case 'logout': unset($_SESSION['user'],$_SESSION['session_started'],$_SESSION['last_activity']); session_regenerate_id(true); $_SESSION['csrf']=bin2hex(random_bytes(32)); flash('You have signed out.'); redirect('index.php?page=login');
            case 'ticket-save':
                $actor=requireLogin(); if(isReadOnly($actor)) throw new RuntimeException('Read-only users cannot change tickets.'); $id=(int)($_POST['id'] ?? 0); $title=trim($_POST['title'] ?? ''); $description=trim($_POST['description'] ?? ''); $assignee=(int)($_POST['assignee_id'] ?? 0) ?: null;
                if ($title === '' || $description === '') throw new RuntimeException('Title and description are required.');
                if ($assignee) { $check=db()->prepare('SELECT id FROM users WHERE id=?'); $check->execute([$assignee]); if (!$check->fetch()) throw new RuntimeException('Choose an existing user as assignee.'); }
                if ($id) {
                    $check=db()->prepare('SELECT created_by FROM tickets WHERE id=?'); $check->execute([$id]); $existing=$check->fetch();
                    if (!$existing || ((int)$existing['created_by'] !== (int)$actor['id'] && !isAdmin($actor))) throw new RuntimeException('You cannot update this ticket.');
                    db()->prepare('UPDATE tickets SET title=?,description=?,assignee_id=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$title,$description,$assignee,$id]);
                    flash('Ticket updated.');
                } else {
                    $ticketNo = random_int(100000,999999); $stmt=db()->prepare('INSERT INTO tickets (ticket_number,title,description,created_by,assignee_id) VALUES (?,?,?,?,?)');
                    for ($attempt=0; $attempt<5; $attempt++) { try { $stmt->execute([$ticketNo,$title,$description,$actor['id'],$assignee]); break; } catch (PDOException $error) { if ($attempt===4) throw $error; $ticketNo=random_int(100000,999999); } }
                    flash('Ticket created.');
                }
                redirect('index.php?page=tickets');
            case 'ticket-delete':
                $actor=requireLogin(); if(isReadOnly($actor)) throw new RuntimeException('Read-only users cannot change tickets.'); $id=(int)($_POST['id'] ?? 0); $stmt=db()->prepare('SELECT created_by FROM tickets WHERE id=?'); $stmt->execute([$id]); $ticket=$stmt->fetch();
                if (!$ticket || ((int)$ticket['created_by'] !== (int)$actor['id'] && !isAdmin($actor))) throw new RuntimeException('You cannot delete this ticket.');
                db()->prepare('DELETE FROM tickets WHERE id=?')->execute([$id]); flash('Ticket deleted.'); redirect('index.php?page=tickets');
            case 'user-save':
                $actor=requireLogin(); if(isReadOnly($actor)) throw new RuntimeException('Read-only users cannot change account details.'); $id=(int)($_POST['id'] ?? $actor['id']); if ($id !== (int)$actor['id'] && !isAdmin($actor)) throw new RuntimeException('You cannot update this user.');
                $first=trim($_POST['first_name'] ?? ''); $last=trim($_POST['last_name'] ?? ''); $email=strtolower(trim($_POST['email'] ?? ''));
                if ($first==='' || $last==='' || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter your name and a valid email.');
                db()->prepare('UPDATE users SET first_name=?,last_name=?,email=? WHERE id=?')->execute([$first,$last,$email,$id]);
                if (isAdmin($actor) && isset($_POST['role_id'])) { $roleCheck=db()->prepare('SELECT id FROM roles WHERE id=?'); $roleCheck->execute([(int)$_POST['role_id']]); if (!$roleCheck->fetch()) throw new RuntimeException('Choose a valid role.'); db()->prepare('UPDATE users SET role_id=? WHERE id=?')->execute([(int)$_POST['role_id'],$id]); }
                if (!empty($_POST['password'])) { if (strlen($_POST['password'])<8) throw new RuntimeException('Password must be at least 8 characters.'); db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($_POST['password'],PASSWORD_BCRYPT),$id]); }
                flash('User updated.'); redirect($id===(int)$actor['id']?'index.php?page=profile':'index.php?page=users');
            case 'user-delete':
                $actor=requireLogin(); if (!isAdmin($actor)) throw new RuntimeException('Admin access required.'); $id=(int)($_POST['id'] ?? 0);
                if ($id===(int)$actor['id']) throw new RuntimeException('You cannot delete your own admin account.');
                db()->prepare('DELETE FROM users WHERE id=?')->execute([$id]); flash('User deleted.'); redirect('index.php?page=users');
            case 'role-save':
                $actor=requireLogin(); if (!isAdmin($actor)) throw new RuntimeException('Admin access required.'); $id=(int)($_POST['id'] ?? 0); $name=trim($_POST['name'] ?? ''); $description=trim($_POST['description'] ?? '');
                if ($name==='') throw new RuntimeException('Role name is required.');
                if ($id) db()->prepare('UPDATE roles SET name=?,description=? WHERE id=?')->execute([$name,$description,$id]); else db()->prepare('INSERT INTO roles (name,description) VALUES (?,?)')->execute([$name,$description]);
                flash('Role saved.'); redirect('index.php?page=roles');
            case 'role-delete':
                $actor=requireLogin(); if (!isAdmin($actor)) throw new RuntimeException('Admin access required.'); $id=(int)($_POST['id'] ?? 0);
                $role=db()->prepare('SELECT name FROM roles WHERE id=?'); $role->execute([$id]); if ($role->fetchColumn()==='Admin') throw new RuntimeException('The Admin role cannot be deleted.');
                db()->prepare('DELETE FROM roles WHERE id=?')->execute([$id]); flash('Role deleted.'); redirect('index.php?page=roles');
        }
    }
    $user=currentUser();
    switch ($page) {
        case 'signup':
        case 'login':
            $isSignup=$page==='signup'; layout($isSignup?'Create your account':'Sign in', function() use($isSignup) { ?><section class="card narrow"><form method="post"><?= csrfField() ?><?php if($isSignup){formInput('First name','first_name');formInput('Last name','last_name');} formInput('Email','email','', 'email');formInput('Password','password','','password'); ?><button class="button" type="submit"><?= $isSignup?'Create account':'Sign in' ?></button></form><p class="muted"><?= $isSignup?'Already registered? <a href="index.php?page=login">Sign in</a>':'New here? <a href="index.php?page=signup">Create an account</a>' ?></p></section><?php }); break;
        case 'tickets':
            $actor=requireLogin(); $stmt=db()->prepare('SELECT t.*, CONCAT(c.first_name,\' \',c.last_name) creator, CONCAT(a.first_name,\' \',a.last_name) assignee FROM tickets t JOIN users c ON c.id=t.created_by LEFT JOIN users a ON a.id=t.assignee_id WHERE ?=1 OR t.created_by=? OR t.assignee_id=? ORDER BY t.created_at DESC'); $stmt->execute([isAdmin($actor)?1:0,$actor['id'],$actor['id']]); $tickets=$stmt->fetchAll();
            layout('Tickets', function() use($tickets,$actor) { ?><div class="toolbar"><p class="muted">Tickets you created or are assigned to.</p><?php if(!isReadOnly($actor)): ?><a class="button" href="index.php?page=ticket-edit">New ticket</a><?php endif; ?></div><div class="card table-wrap"><table><thead><tr><th>Ticket</th><th>Title</th><th>Created by</th><th>Assignee</th><th>Updated</th><th></th></tr></thead><tbody><?php foreach($tickets as $t): ?><tr><td>#<?= e($t['ticket_number']) ?></td><td><a href="index.php?page=ticket-view&id=<?= (int)$t['id'] ?>"><?= e($t['title']) ?></a></td><td><?= e($t['creator']) ?></td><td><?= e($t['assignee'] ?: 'Unassigned') ?></td><td><?= e($t['updated_at']) ?></td><td><?php if(!isReadOnly($actor)&&(isAdmin($actor)||(int)$t['created_by']===(int)$actor['id'])): ?><a href="index.php?page=ticket-edit&id=<?= (int)$t['id'] ?>">Edit</a><?php endif; ?></td></tr><?php endforeach; ?><?php if(!$tickets): ?><tr><td colspan="6" class="empty">No tickets yet.</td></tr><?php endif; ?></tbody></table></div><?php }); break;
        case 'ticket-view':
            $actor=requireLogin(); $stmt=db()->prepare('SELECT t.*, CONCAT(c.first_name,\' \',c.last_name) creator, CONCAT(a.first_name,\' \',a.last_name) assignee FROM tickets t JOIN users c ON c.id=t.created_by LEFT JOIN users a ON a.id=t.assignee_id WHERE t.id=?'); $stmt->execute([(int)($_GET['id']??0)]); $t=$stmt->fetch(); if(!$t||(!isAdmin($actor)&&(int)$t['created_by']!==(int)$actor['id']&&(int)$t['assignee_id']!==(int)$actor['id'])) throw new RuntimeException('Ticket not found or access denied.');
            layout('Ticket #'.$t['ticket_number'], function() use($t,$actor){ ?><article class="card"><div class="toolbar"><div><p class="eyebrow">Ticket #<?= e($t['ticket_number']) ?></p><h2><?= e($t['title']) ?></h2></div><?php if(!isReadOnly($actor)&&(isAdmin($actor)||(int)$t['created_by']===(int)$actor['id'])): ?><a class="button secondary" href="index.php?page=ticket-edit&id=<?= (int)$t['id'] ?>">Edit ticket</a><?php endif; ?></div><p class="preserve-lines"><?= e($t['description']) ?></p><dl class="details"><dt>Created by</dt><dd><?= e($t['creator']) ?></dd><dt>Assignee</dt><dd><?= e($t['assignee']?:'Unassigned') ?></dd><dt>Created</dt><dd><?= e($t['created_at']) ?></dd></dl><?php if(!isReadOnly($actor)&&(isAdmin($actor)||(int)$t['created_by']===(int)$actor['id'])): ?><form method="post" action="index.php?page=ticket-delete"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="button danger">Delete ticket</button></form><?php endif; ?></article><?php }); break;
        case 'ticket-edit':
            $actor=requireLogin(); if(isReadOnly($actor))throw new RuntimeException('Read-only users cannot change tickets.'); $id=(int)($_GET['id']??0); $ticket=['title'=>'','description'=>'','assignee_id'=>'']; if($id){$s=db()->prepare('SELECT * FROM tickets WHERE id=?');$s->execute([$id]);$ticket=$s->fetch()?:throw new RuntimeException('Ticket not found.');if((int)$ticket['created_by']!==(int)$actor['id']&&!isAdmin($actor))throw new RuntimeException('You cannot edit this ticket.');} $people=db()->query('SELECT id,first_name,last_name FROM users ORDER BY first_name')->fetchAll();
            layout($id?'Edit ticket':'New ticket', function() use($ticket,$id,$people){ ?><section class="card narrow"><form method="post" action="index.php?page=ticket-save"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php formInput('Title','title',$ticket['title']); ?><label>Description<textarea name="description" rows="7" required><?= e($ticket['description']) ?></textarea></label><label>Assignee<select name="assignee_id"><option value="">Unassigned</option><?php foreach($people as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (int)$ticket['assignee_id']===(int)$p['id']?'selected':'' ?>><?= e($p['first_name'].' '.$p['last_name']) ?></option><?php endforeach; ?></select></label><button class="button">Save ticket</button></form></section><?php }); break;
        case 'profile':
        case 'users':
            $actor=requireLogin(); if($page==='users'&&!isAdmin($actor))throw new RuntimeException('Admin access required.'); $target=$actor; if($page==='users'){ $id=(int)($_GET['id']??0); if($id){$s=db()->prepare('SELECT * FROM users WHERE id=?');$s->execute([$id]);$target=$s->fetch()?:throw new RuntimeException('User not found.');} else { $rows=db()->query('SELECT u.id,u.first_name,u.last_name,u.email,r.name role_name FROM users u JOIN roles r ON r.id=u.role_id ORDER BY u.id')->fetchAll(); layout('Users',function() use($rows,$actor){ ?><div class="card table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th></th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?= e($r['first_name'].' '.$r['last_name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['role_name']) ?></td><td><a href="index.php?page=users&id=<?= (int)$r['id'] ?>">Edit</a> <?php if((int)$r['id']!==(int)$actor['id']): ?><form class="inline" method="post" action="index.php?page=user-delete"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="link danger-text">Delete</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php }); break; } }
            $roleOptions=($page==='users' && isAdmin($actor)) ? db()->query('SELECT id,name FROM roles ORDER BY id')->fetchAll() : [];
            layout($page==='profile'?'My account':'Edit user',function() use($target,$page,$actor,$roleOptions){ ?><section class="card narrow"><form method="post" action="index.php?page=user-save"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$target['id'] ?>"><?php formInput('First name','first_name',$target['first_name']);formInput('Last name','last_name',$target['last_name']);formInput('Email','email',$target['email'],'email');if($roleOptions): ?><label>Role<select name="role_id"><?php foreach($roleOptions as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (int)($target['role_id']??0)===(int)$r['id']?'selected':'' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></label><?php endif; formInput('New password (leave blank to keep current)','password','','password',false); ?><button class="button">Save changes</button></form></section><?php }); break;
        case 'roles':
            $actor=requireLogin(); if(!isAdmin($actor))throw new RuntimeException('Admin access required.'); $roles=db()->query('SELECT r.*,COUNT(u.id) user_count FROM roles r LEFT JOIN users u ON u.role_id=r.id GROUP BY r.id ORDER BY r.id')->fetchAll(); $edit=null; if(isset($_GET['id'])){$s=db()->prepare('SELECT * FROM roles WHERE id=?');$s->execute([(int)$_GET['id']]);$edit=$s->fetch()?:null;}
            layout('Roles',function() use($roles,$edit){ ?><div class="split"><section class="card"><h2><?= $edit?'Edit role':'Add a role' ?></h2><form method="post" action="index.php?page=role-save"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)($edit['id']??0) ?>"><?php formInput('Name','name',$edit['name']??''); ?><label>Description<textarea name="description" rows="3"><?= e($edit['description']??'') ?></textarea></label><button class="button">Save role</button></form></section><section class="card"><h2>Available roles</h2><?php foreach($roles as $r): ?><div class="role-row"><div><strong><?= e($r['name']) ?></strong><p class="muted"><?= e($r['description']) ?> · <?= (int)$r['user_count'] ?> users</p></div><div><a href="index.php?page=roles&id=<?= (int)$r['id'] ?>">Edit</a> <?php if($r['name']!=='Admin'): ?><form class="inline" method="post" action="index.php?page=role-delete"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="link danger-text">Delete</button></form><?php endif; ?></div></div><?php endforeach; ?></section></div><?php }); break;
        default: http_response_code(404); layout('Page not found',function(){ ?><section class="card"><p>This page does not exist.</p><a href="index.php">Return to tickets</a></section><?php });
    }
} catch (Throwable $error) {
    error_log(get_class($error) . ': ' . $error->getMessage());
    $message=$error instanceof RuntimeException ? $error->getMessage() : 'The request could not be completed. Check the application log for details.';
    $backUrl = in_array($page, ['login', 'signup'], true) ? 'index.php?page=' . $page : 'index.php?page=tickets';
    $backLabel = $page === 'login' ? 'Return to sign in' : ($page === 'signup' ? 'Return to sign up' : 'Return to tickets');
    http_response_code(400); layout('Something went wrong',function() use($message,$backUrl,$backLabel){ ?><section class="card"><p><?= e($message) ?></p><a class="button secondary" href="<?= e($backUrl) ?>"><?= e($backLabel) ?></a></section><?php });
}
