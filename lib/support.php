<?php
declare(strict_types=1);

function support_json(array $allow): array {
    $contentType = trim(strtolower(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
    if ($contentType !== 'application/json' || !empty($_FILES)) {
        reject('Support accepts plain-text messages only. Attachments are not accepted.', 415);
    }
    $data = body();
    if (array_diff(array_keys($data), $allow)) reject('Unexpected support fields.');
    return $data;
}

/** Keep Unicode text, allow message line breaks, and reject non-printable control bytes. */
function support_text(array $data, string $key, int $max, bool $multiline = false): string {
    $value = sval($data, $key, $max);
    if (preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/\p{Cc}/u', $value)) {
        reject($multiline ? 'Remove unsupported control characters from the message.' : 'The subject must be on one line.');
    }
    if ($multiline) $value = str_replace(["\r\n", "\r"], "\n", $value);
    else if (preg_match('/[\p{Zl}\p{Zp}]/u', $value)) reject('The subject must be on one line.');
    return $value;
}

function support_ticket(array $record, bool $staff): array {
    $ticket = [
        'id' => (int)$record['id'], 'subject' => $record['subject'],
        'status' => $record['status'], 'priority' => $record['priority'],
        'created_at' => iso($record['created_at']), 'updated_at' => iso($record['updated_at']),
    ];
    if ($staff) {
        $ticket['user_id'] = (int)$record['user_id'];
        $ticket['username'] = $record['username'];
    }
    return $ticket;
}

/** A ticket ID isn't an authorization token; customer's owner condition is in SQL. */
function support_record(int $id, array $user, bool $staff, bool $lock = false): array {
    $sql = 'SELECT t.id,t.user_id,t.subject,t.status,t.priority,t.created_at,t.updated_at';
    if ($staff) $sql .= ',u.username';
    $sql .= ' FROM rehmat_support_ticket t';
    if ($staff) $sql .= ' JOIN auth_user u ON u.id=t.user_id';
    $sql .= $staff ? ' WHERE t.id=?' : ' WHERE t.id=? AND t.user_id=?';
    if ($lock) $sql .= ' FOR UPDATE';
    $row = one($sql, $staff ? [$id] : [$id, (int)$user['id']]);
    if (!$row) reject('Support ticket not found.', 404);
    return $row;
}

function support_messages(int $id): array {
    // Fetch the 300 latest messages, then render chronologically.
    $found = array_reverse(rows('SELECT id,message,sender,created_at FROM rehmat_support_message WHERE ticket_id=? ORDER BY id DESC LIMIT 300', [$id]));
    return array_map(
        static fn(array $r): array => [
            'id' => (int)$r['id'], 'message' => $r['message'],
            'sender' => $r['sender'], 'created_at' => iso($r['created_at']),
        ],
        $found
    );
}

function support_detail(int $id, array $user, bool $staff): array {
    return [
        'ticket' => support_ticket(support_record($id, $user, $staff), $staff),
        'messages' => support_messages($id),
    ];
}

function support_lists(array $user, bool $staff): array {
    if ($staff) {
        $found = rows("SELECT t.id,t.user_id,t.subject,t.status,t.priority,t.created_at,t.updated_at,u.username
            FROM rehmat_support_ticket t JOIN auth_user u ON u.id=t.user_id
            ORDER BY (t.status='open') DESC,(t.priority='urgent') DESC,t.updated_at DESC,t.id DESC LIMIT 100");
    } else {
        $found = rows('SELECT id,subject,status,priority,created_at,updated_at FROM rehmat_support_ticket
            WHERE user_id=? ORDER BY updated_at DESC,id DESC LIMIT 100', [(int)$user['id']]);
    }
    return array_map(static fn(array $r): array => support_ticket($r, $staff), $found);
}

function support_add_message(int $ticketId, int $userId, bool $staff, string $message, string $when): void {
    write('INSERT INTO rehmat_support_message(ticket_id,author_id,sender,message,created_at) VALUES(?,?,?,?,?)',
        [$ticketId, $userId, $staff ? 'staff' : 'customer', $message, $when]);
}

function support_create(array $user, array $data): array {
    $subject = support_text($data, 'subject', 140);
    $message = support_text($data, 'message', 4000, true);
    $id = tx(function () use ($user, $subject, $message): int {
        // Check the switch under a row lock so an enabled request isn't raced by a disable.
        $configuration = one('SELECT support_enabled FROM farm_config WHERE id=1 FOR UPDATE');
        if ($configuration === null || !(bool)$configuration['support_enabled']) {
            reject('New support tickets are paused. Existing tickets are still available.', 409);
        }
        $when = utc_now();
        write('INSERT INTO rehmat_support_ticket(user_id,subject,status,priority,created_at,updated_at) VALUES(?,?,?,?,?,?)',
            [(int)$user['id'], $subject, 'open', 'normal', $when, $when]);
        $id = (int)db()->lastInsertId();
        support_add_message($id, (int)$user['id'], false, $message, $when);
        return $id;
    });
    return support_detail($id, $user, false);
}

function support_change(int $id, array $user, bool $staff, array $data): array {
    $message = array_key_exists('message', $data) ? support_text($data, 'message', 4000, true) : null;
    $status = array_key_exists('status', $data) ? sval($data, 'status', 12) : null;
    $priority = array_key_exists('priority', $data) ? sval($data, 'priority', 12) : null;
    if ($status !== null && !in_array($status, ['open', 'resolved'], true)) reject('Invalid ticket status.');
    if ($priority !== null && !in_array($priority, ['normal', 'urgent'], true)) reject('Invalid ticket priority.');
    if ($message === null && $status === null && $priority === null) reject('Add a reply or change a ticket setting.');

    tx(function () use ($id, $user, $staff, $message, $status, $priority): void {
        $current = support_record($id, $user, $staff, true);
        if ($message !== null && $current['status'] === 'resolved') {
            reject('This ticket is resolved. A staff member must reopen it before another reply.', 409);
        }
        $nextStatus = $status ?? $current['status'];
        $nextPriority = $priority ?? $current['priority'];
        $statusChanged = $nextStatus !== $current['status'];
        $priorityChanged = $nextPriority !== $current['priority'];
        if ($message === null && !$statusChanged && !$priorityChanged) return;

        $when = utc_now();
        if ($message !== null) support_add_message($id, (int)$user['id'], $staff, $message, $when);
        write('UPDATE rehmat_support_ticket SET status=?,priority=?,updated_at=? WHERE id=?',
            [$nextStatus, $nextPriority, $when, $id]);
        if ($staff) {
            $changes = [];
            if ($message !== null) $changes[] = 'staff replied';
            if ($statusChanged) $changes[] = $nextStatus === 'open' ? 'reopened' : 'resolved';
            if ($priorityChanged) $changes[] = 'priority set to '.$nextPriority;
            notice((int)$current['user_id'], 'Support ticket #'.$id.': '.implode('; ', $changes).'.');
        }
    });
    return support_detail($id, $user, $staff);
}

// This module runs behind public/index.php's session, same-origin and CSRF checks.
function support_routes(string $method, string $path): bool {
    if (!preg_match('#\A/api/(staff/)?support(?:/([1-9][0-9]{0,17}))?/?\z#D', $path, $matches)) return false;
    if (!in_array($method, ['GET', 'POST'], true)) reject('Method not allowed.', 405);
    $staff = ($matches[1] ?? '') === 'staff/';
    $id = isset($matches[2]) && $matches[2] !== '' ? (int)$matches[2] : null;
    $user = actor($staff);
    if (!$staff && $user['is_staff']) reject('Customer access required.', 403);
    if ($method === 'GET') {
        if ($id !== null) respond(support_detail($id, $user, $staff));
        $list = ['tickets' => support_lists($user, $staff)];
        if (!$staff) $list['enabled'] = (bool)(cfg()['support_enabled'] ?? true);
        respond($list);
    }

    if ($id === null) {
        if ($staff) reject('Method not allowed.', 405);
        rate_limit('support-new:'.(int)$user['id'], 8);
        respond(support_create($user, support_json(['subject', 'message'])), 201);
    }
    rate_limit('support-reply:'.(int)$user['id'], $staff ? 90 : 35);
    respond(support_change($id, $user, $staff, support_json($staff ? ['message', 'status', 'priority'] : ['message'])));
}
