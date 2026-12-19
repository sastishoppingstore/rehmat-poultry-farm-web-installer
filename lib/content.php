<?php
declare(strict_types=1);

const REHMAT_CONTENT_KEYS = [
    'gallery' => ['title', 'caption'],
    'reviews' => ['author', 'rating', 'body', 'consent'],
    'policies' => ['slug', 'title', 'body'],
    'documents' => ['title', 'issuer', 'issued_on', 'expires_on', 'note', 'verified'],
];

function content_json(array $keys): array {
    $type = trim(strtolower(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
    if ($type !== 'application/json' || !empty($_FILES)) reject('Expected a JSON request.', 415);
    $data = body();
    if (array_diff(array_keys($data), $keys)) reject('Unexpected content fields.');
    return $data;
}

function content_bool(array $data, string $key): bool {
    if (!isset($data[$key]) || !is_bool($data[$key])) reject("Invalid $key.");
    return $data[$key];
}

function content_text(array $data, string $key, int $max, bool $required = true, bool $multiline = false): string {
    $value = sval($data, $key, $max, $required);
    if (preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\p{Cc}\p{Zl}\p{Zp}]/u', $value)) {
        reject("Invalid text in $key.");
    }
    return $multiline ? str_replace(["\r\n", "\r"], "\n", $value) : $value;
}

function content_today(): string {
    return (new DateTimeImmutable('today', new DateTimeZone('Asia/Karachi')))->format('Y-m-d');
}

function content_date(array $data, string $key): ?string {
    $value = sval($data, $key, 10, false);
    if ($value === '') return null;
    if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $m)
            || (int)$m[1] < 1000 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        reject("Use a valid YYYY-MM-DD date for $key.");
    }
    return $value;
}

function content_normalize(string $kind, array $in): array {
    if ($kind === 'gallery') return [
        'title' => content_text($in, 'title', 120),
        'caption' => content_text($in, 'caption', 600, false, true),
    ];
    if ($kind === 'reviews') return [
        'author' => content_text($in, 'author', 90),
        'rating' => integer($in, 'rating', 1, 5),
        'body' => content_text($in, 'body', 3000, true, true),
        'consent' => array_key_exists('consent', $in) ? content_bool($in, 'consent') : false,
    ];
    if ($kind === 'policies') {
        $slug = sval($in, 'slug', 80);
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug)) reject('Use a lowercase policy slug, such as privacy-policy.');
        return [
            'slug' => $slug,
            'title' => content_text($in, 'title', 160),
            'body' => content_text($in, 'body', 7000, true, true),
        ];
    }
    $issue = content_date($in, 'issued_on');
    $expiry = content_date($in, 'expires_on');
    if ($issue !== null && $expiry !== null && $expiry < $issue) reject('Expiry cannot be before issuance.');
    return [
        'title' => content_text($in, 'title', 150),
        'issuer' => content_text($in, 'issuer', 140, false),
        'issued_on' => $issue,
        'expires_on' => $expiry,
        'note' => content_text($in, 'note', 700, false, true),
        'verified' => array_key_exists('verified', $in) ? content_bool($in, 'verified') : false,
    ];
}

function content_details(array $row): array {
    return json_decode((string)$row['details'], true, 16, JSON_THROW_ON_ERROR);
}

function content_eligible(array $row, array $data): bool {
    if (!(bool)$row['published']) return false;
    return match ($row['kind']) {
        'gallery' => ($row['revision'] ?? null) !== null,
        'reviews' => ($data['consent'] ?? false) === true,
        'documents' => ($row['revision'] ?? null) !== null
            && ($data['verified'] ?? false) === true && !empty($data['issued_on'])
            && $data['issued_on'] <= content_today()
            && (empty($data['expires_on']) || $data['expires_on'] >= content_today()),
        default => true,
    };
}

function content_serialize(array $row, bool $staff): ?array {
    $details = content_details($row);
    if (!$staff && !content_eligible($row, $details)) return null;
    // Serialize a known set of keys; do not copy operational or private fields to the public API.
    $result = ['id' => (int)$row['id']];
    foreach (REHMAT_CONTENT_KEYS[$row['kind']] as $key) {
        if (!$staff && in_array($key, ['consent', 'verified'], true)) continue;
        $result[$key] = $details[$key] ?? null;
    }
    if (in_array($row['kind'], ['gallery', 'documents'], true)) {
        $path = ($staff ? '/api/staff/content/' : '/api/content/').$row['kind'].'/'.$row['id'].'/image/';
        $result['image_url'] = $row['revision'] ? url_for($path).'?v='.$row['revision'] : null;
        $result['image_alt'] = $row['alt'] ?? '';
    }
    if ($row['kind'] === 'documents') {
        $result['disclaimer'] = 'Document uploaded by the farm. Publication does not imply endorsement by a regulator.';
    }
    if ($staff) {
        $result['published'] = (bool)$row['published'];
        $result['publicly_visible'] = content_eligible($row, $details);
        $result['sort_order'] = (int)$row['sort_order'];
        $result['updated_at'] = iso($row['updated_at']);
    }
    return $result;
}

function content_find(string $kind, int $id, bool $lock = false): ?array {
    if ($lock) return one('SELECT * FROM rehmat_content WHERE kind=? AND id=? FOR UPDATE', [$kind, $id]);
    return one('SELECT c.*, i.alt, i.revision FROM rehmat_content c LEFT JOIN rehmat_content_image i ON i.item_id=c.id
        WHERE c.kind=? AND c.id=?', [$kind, $id]);
}

function content_catalog(bool $staff): array {
    $found = [];
    foreach (array_keys(REHMAT_CONTENT_KEYS) as $kind) {
        $query = 'SELECT c.*,i.revision,i.alt FROM rehmat_content c LEFT JOIN rehmat_content_image i ON i.item_id=c.id WHERE c.kind=?'
            .($staff ? '' : ' AND c.published=1').' ORDER BY c.sort_order ASC,c.id DESC LIMIT 150';
        $found[$kind] = array_values(array_filter(array_map(
            static fn(array $entry): ?array => content_serialize($entry, $staff), rows($query, [$kind])
        )));
    }
    return $found;
}

function content_audit(int $id, string $kind, string $action, int $actorId): void {
    write('INSERT INTO rehmat_content_audit(item_id,kind,action_taken,actor_id,created_at) VALUES(?,?,?,?,?)',
        [$id, $kind, $action, $actorId, utc_now()]);
    admin_event($actorId, 'cms_'.$kind.'_'.$action, 'Content '.$kind.' #'.$id.': '.$action.'.');
}

function content_save(string $kind, array $incoming, int $actorId): array {
    if (array_key_exists('action', $incoming)) {
        if ($incoming['action'] !== 'delete' || array_diff(array_keys($incoming), ['id', 'action'])) reject('Invalid content action.');
        $id = integer($incoming, 'id', 1, PHP_INT_MAX);
        tx(function () use ($kind, $id, $actorId): void {
            if ($kind === 'policies') one('SELECT id FROM farm_config WHERE id=1 FOR UPDATE');
            if (!content_find($kind, $id, true)) reject('Content not found.', 404);
            write('DELETE FROM rehmat_content WHERE kind=? AND id=?', [$kind, $id]);
            content_audit($id, $kind, 'deleted', $actorId);
        });
        return ['ok' => true];
    }
    $id = array_key_exists('id', $incoming) ? integer($incoming, 'id', 1, PHP_INT_MAX) : null;
    try {
        $saved = tx(function () use ($kind, $id, $actorId, $incoming): array {
            if ($kind === 'policies') one('SELECT id FROM farm_config WHERE id=1 FOR UPDATE');
            $old = $id === null ? null : content_find($kind, $id, true);
            if ($id !== null && !$old) reject('Content not found.', 404);
            $oldDetails = $old ? content_details($old) : [];
            $data = content_normalize($kind, array_replace($oldDetails, $incoming));
            $oldPublished = (bool)($old['published'] ?? false);
            $published = array_key_exists('published', $incoming) ? content_bool($incoming, 'published') : $oldPublished;
            $sort = array_key_exists('sort_order', $incoming) ? integer($incoming, 'sort_order', 0, 999999) : (int)($old['sort_order'] ?? 0);
            if ($published) {
                if ($kind === 'reviews') {
                    $changed = !$oldPublished || $data['author'] !== ($oldDetails['author'] ?? null)
                        || $data['body'] !== ($oldDetails['body'] ?? null) || $data['rating'] !== ($oldDetails['rating'] ?? null);
                    if (!$data['consent'] || ($changed && ($incoming['consent'] ?? false) !== true)) {
                        reject('Record the author’s permission before publishing this exact review.');
                    }
                }
                if (in_array($kind, ['gallery', 'documents'], true)
                        && ($id === null || !one('SELECT item_id FROM rehmat_content_image WHERE item_id=?', [$id]))) {
                    reject('Upload a real image to this draft before publishing.');
                }
                if ($kind === 'documents') {
                    $changed = !$oldPublished || $data !== content_normalize($kind, $oldDetails);
                    if (!$data['verified'] || ($changed && ($incoming['verified'] ?? false) !== true)
                            || $data['issued_on'] === null || $data['issuer'] === ''
                            || $data['issued_on'] > content_today()
                            || ($data['expires_on'] !== null && $data['expires_on'] < content_today())) {
                        reject('Verify the real document, issuer, dates and permission to publish before making it public.');
                    }
                }
            }
            $now = utc_now();
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if ($id === null) {
                write('INSERT INTO rehmat_content(kind,slug,details,published,sort_order,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)',
                    [$kind, $data['slug'] ?? null, $json, $published, $sort, $actorId, $now, $now]);
                $id = (int)db()->lastInsertId();
                content_audit($id, $kind, $published ? 'published' : 'created', $actorId);
            } else {
                write('UPDATE rehmat_content SET slug=?,details=?,published=?,sort_order=?,updated_by=?,updated_at=? WHERE id=?',
                    [$data['slug'] ?? null, $json, $published, $sort, $actorId, $now, $id]);
                $action = $published !== $oldPublished ? ($published ? 'published' : 'unpublished') : 'updated';
                content_audit($id, $kind, $action, $actorId);
            }
            return content_serialize(content_find($kind, $id), true);
        });
    } catch (PDOException $e) {
        if ($kind === 'policies' && duplicate($e)) reject('This policy address is already used.', 409);
        throw $e;
    }
    return $saved;
}

function content_change_image(string $kind, int $id, int $actorId): array {
    if (!content_find($kind, $id)) reject('Content not found.', 404);
    $type = trim(strtolower(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
    $remove = false;
    $image = null;
    $alt = '';
    if ($type === 'application/json') {
        $data = content_json(['remove']);
        if (($data['remove'] ?? null) !== true) reject('Invalid image removal.');
        $remove = true;
    } elseif ($type === 'multipart/form-data') {
        if (array_diff(array_keys($_FILES), ['image']) || array_diff(array_keys($_POST), ['alt'])) reject('Unexpected upload fields.');
        $image = sanitize_image($_FILES['image'] ?? []);
        $alt = content_text($_POST, 'alt', 140, false);
    } else {
        reject('Use the image field and upload a JPG, PNG or WebP.', 415);
    }
    return tx(function () use ($kind, $id, $actorId, $remove, $image, $alt): array {
        $record = content_find($kind, $id, true);
        if (!$record) reject('Content not found.', 404);
        $now = utc_now();
        if ($remove) {
            write('DELETE FROM rehmat_content_image WHERE item_id=?', [$id]);
        } else {
            if (one('SELECT item_id FROM rehmat_content_image WHERE item_id=?', [$id])) {
                write('UPDATE rehmat_content_image SET image=?,alt=?,revision=?,updated_by=?,updated_at=? WHERE item_id=?',
                    [$image, $alt, bin2hex(random_bytes(12)), $actorId, $now, $id]);
            } else {
                write('INSERT INTO rehmat_content_image(item_id,image,alt,revision,updated_by,updated_at) VALUES(?,?,?,?,?,?)',
                    [$id, $image, $alt, bin2hex(random_bytes(12)), $actorId, $now]);
            }
        }
        // A different company document has not inherited the previous attestation.
        if ($kind === 'documents') {
            $details = content_details($record);
            $details['verified'] = false;
            write('UPDATE rehmat_content SET details=?,published=0,updated_by=?,updated_at=? WHERE id=?',
                [json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $actorId, $now, $id]);
        } elseif ($remove) {
            write('UPDATE rehmat_content SET published=0,updated_by=?,updated_at=? WHERE id=?', [$actorId, $now, $id]);
        } else {
            write('UPDATE rehmat_content SET updated_by=?,updated_at=? WHERE id=?', [$actorId, $now, $id]);
        }
        content_audit($id, $kind, $remove ? 'image_removed' : 'image_uploaded', $actorId);
        return content_serialize(content_find($kind, $id), true);
    });
}

function content_serve_image(string $kind, int $id, bool $staff): never {
    $record = one('SELECT c.kind,c.details,c.published,i.revision,i.image FROM rehmat_content c
        JOIN rehmat_content_image i ON i.item_id=c.id WHERE c.kind=? AND c.id=?'.($staff ? '' : ' AND c.published=1'), [$kind, $id]);
    if (!$record || (!$staff && !content_eligible($record, content_details($record)))) reject('Image not found.', 404);
    if (isset($_GET['v']) && (!is_string($_GET['v']) || $_GET['v'] !== $record['revision'])) reject('Image not found.', 404);
    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $record['image'];
    exit;
}

function content_routes(string $method, string $path): bool {
    if (!preg_match('#\A/api/(staff/)?content(?:/(gallery|reviews|policies|documents)(?:/([1-9][0-9]{0,17})/image)?)?/?\z#D', $path, $matches)) return false;
    $staff = ($matches[1] ?? '') === 'staff/';
    $kind = ($matches[2] ?? '') ?: null;
    $id = ($matches[3] ?? '') !== '' ? (int)$matches[3] : null;
    $user = $staff ? require_capability('content') : null;
    if ($method === 'GET' && $kind === null) respond(content_catalog($staff));
    if ($id !== null && in_array($kind, ['gallery', 'documents'], true)) {
        if ($method === 'GET') content_serve_image($kind, $id, $staff);
        if ($method === 'POST' && $staff) respond(content_change_image($kind, $id, (int)$user['id']));
    }
    if ($staff && $method === 'POST' && $kind !== null && $id === null) {
        $data = content_json(array_merge(['id', 'action', 'published', 'sort_order'], REHMAT_CONTENT_KEYS[$kind]));
        respond(content_save($kind, $data, (int)$user['id']));
    }
    reject('Method not allowed.', 405);
}
