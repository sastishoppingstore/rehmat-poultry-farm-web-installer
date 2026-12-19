<?php
declare(strict_types=1);

/** Normalize receipt or prize uploads to a fresh, metadata-free JPEG. */
function sanitize_image(array $file): string
{
    $maxBytes = 5 * 1024 * 1024;
    $error = $file['error'] ?? null;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        reject('Choose an image up to 5 MiB.');
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name'])) {
        reject('Choose a JPG, PNG or WebP image.');
    }
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        reject('Image processing is not available on this site.', 503);
    }
    $path = $file['tmp_name'];
    $bytes = @file_get_contents($path, false, null, 0, $maxBytes + 1);
    if (!is_string($bytes) || $bytes === '' || strlen($bytes) > $maxBytes) {
        reject('Choose an image up to 5 MiB.');
    }
    try {
        $info = @getimagesizefromstring($bytes);
    } catch (ValueError | ErrorException $e) {
        $info = false;
    }
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        reject('This file is not a readable JPG, PNG or WebP image.');
    }
    $width = (int)$info[0];
    $height = (int)$info[1];
    if ($width < 1 || $width > 6000 || $height < 1 || $height > 6000 || $width * $height > 20000000) {
        reject('Image dimensions are too large.');
    }
    $maxMem = trim((string)ini_get('memory_limit'));
    if (preg_match('/^(\d+)([KMG]?)$/i', $maxMem, $m)) {
        $bytesLimit = (float)$m[1] * (['K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper($m[2])] ?? 1);
        if ($bytesLimit && memory_get_usage(true) + $width * $height * 8 + 20 * 1048576 > $bytesLimit) {
            reject('Image dimensions are too large for this server.');
        }
    }
    if (reward_animated_raster($bytes, (int)$info[2])) {
        reject('Animated images are not supported.');
    }
    try {
        $raw = @imagecreatefromstring($bytes);
    } catch (ValueError | ErrorException $e) {
        $raw = false;
    }
    unset($bytes);
    if (!$raw instanceof GdImage) {
        reject('This file is not a readable JPG, PNG or WebP image.');
    }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        try {
            $orientation = (int)((@exif_read_data($path, 'IFD0') ?: [])['Orientation'] ?? 1);
            $angles = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90];
            if (in_array($orientation, [2, 5, 7], true)) imageflip($raw, IMG_FLIP_HORIZONTAL);
            if ($orientation === 4) imageflip($raw, IMG_FLIP_VERTICAL);
            if (isset($angles[$orientation])) {
                $rotated = imagerotate($raw, $angles[$orientation], 0);
                if ($rotated instanceof GdImage) {
                    $raw = $rotated;
                    unset($rotated);
                }
            }
        } catch (ValueError | ErrorException $e) {
            // Invalid EXIF does not affect the sanitized pixel data.
        }
    }
    $width = imagesx($raw);
    $height = imagesy($raw);
    $scale = min(1, 1400 / max($width, $height));
    $outW = max(1, (int)round($width * $scale));
    $outH = max(1, (int)round($height * $scale));
    $clean = imagecreatetruecolor($outW, $outH);
    if (!$clean instanceof GdImage) reject('Image processing failed.', 503);
    $white = imagecolorallocate($clean, 255, 255, 255);
    imagefill($clean, 0, 0, $white);
    imagealphablending($clean, true);
    if (!imagecopyresampled($clean, $raw, 0, 0, 0, 0, $outW, $outH, $width, $height)) {
        reject('Image processing failed.', 503);
    }
    unset($raw);
    ob_start();
    try {
        $ok = imagejpeg($clean, null, 84);
        $normalized = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!$ok || !$normalized || strlen($normalized) > 1024 * 1024) {
        reject('Image could not be reduced to the permitted size.');
    }
    return $normalized;
}

/** Walk container chunk headers without decoding metadata or frame payloads. */
function reward_animated_raster(string $data, int $type): bool
{
    $end = strlen($data);
    if ($type === IMAGETYPE_PNG) {
        for ($i = 8; $i + 12 <= $end;) {
            $len = unpack('Nlen', $data, $i)['len'];
            if ($len > $end - $i - 12) break;
            $name = substr($data, $i + 4, 4);
            if ($name === 'acTL') return true;
            if ($name === 'IEND') break;
            $i += 12 + $len;
        }
    } elseif ($type === IMAGETYPE_WEBP) {
        for ($i = 12; $i + 8 <= $end;) {
            $len = unpack('Vlen', $data, $i + 4)['len'];
            if ($len > $end - $i - 8) break;
            $name = substr($data, $i, 4);
            if ($name === 'ANIM' || $name === 'ANMF'
                    || ($name === 'VP8X' && $len >= 1 && (ord($data[$i + 8]) & 2) !== 0)) return true;
            $i += 8 + $len + ($len % 2);
        }
    }
    return false;
}

/** Write a points-only ledger entry. Caller must hold the account row lock. */
function reward_post_points(array $account, int $delta, string $reason, ?int $staffId = null, ?int $orderId = null): void
{
    if (!db()->inTransaction()) {
        throw new LogicException('Reward account mutation requires a transaction');
    }
    $balance = (int)$account['points_balance'] + $delta;
    if ($balance < 0 || $balance > 1000000000000) {
        reject('This would put the reward points balance outside its permitted range.', 409);
    }
    $userId = (int)$account['user_id'];
    write('UPDATE farm_account SET points_balance = ? WHERE user_id = ?', [$balance, $userId]);
    write(
        'INSERT INTO farm_rewardentry (user_id, actor_id, order_id, delta, reason, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$userId, $staffId, $orderId, $delta, $reason, utc_now()]
    );
}

/** Only invoke for a verified physical purchase inside its approval transaction. */
function reward_first_fulfillment(array $account, array $order, string $now): void
{
    if (!db()->inTransaction()) {
        throw new LogicException('Physical fulfillment requires a transaction');
    }
    if (!setting('physical_farm', false) || $account['first_fulfilled_at'] !== null) {
        return;
    }
    $userId = (int)$account['user_id'];
    $orderId = (int)$order['id'];
    $alreadyFulfilled = one('SELECT id FROM farm_lot WHERE user_id = ? AND order_id <> ? LIMIT 1', [$userId, $orderId]);
    write('UPDATE farm_account SET first_fulfilled_at = ? WHERE user_id = ?', [$now, $userId]);
    $amount = (int)$order['referral_points'];
    if ($alreadyFulfilled || $account['referrer_id'] === null || $amount <= 0 || $amount > 10000) {
        return;
    }
    $inviterId = (int)$account['referrer_id'];
    if ($inviterId === $userId) {
        return;
    }
    $inviter = one('SELECT * FROM farm_account WHERE user_id = ? FOR UPDATE', [$inviterId]);
    if (!$inviter) {
        return;
    }
    reward_post_points($inviter, $amount, 'First fulfilled purchase by a direct referral', null, $orderId);
    notice($inviterId, "{$amount} non-cash reward point(s) credited.");
}

// Called inside the verified farm event transaction with this user's account already locked.
function reward_farm_milestones(int $userId, string $metric): void
{
    $total = $metric === 'hens'
        ? one("SELECT COALESCE(SUM(l.quantity),0) n FROM farm_lot l JOIN farm_manualsettlement s ON s.order_id=l.order_id JOIN farm_order o ON o.id=l.order_id WHERE l.user_id=? AND o.kind='purchase' AND o.status='approved'", [$userId])
        : one("SELECT COALESCE(SUM(c.quantity),0) n FROM farm_collection c JOIN farm_lot l ON l.id=c.lot_id JOIN farm_order o ON o.id=l.order_id JOIN farm_manualsettlement s ON s.order_id=o.id WHERE l.user_id=? AND o.kind='purchase' AND o.status='approved'", [$userId]);
    foreach (rows("SELECT * FROM farm_prize WHERE milestone_metric=? AND milestone_target<=? AND active=1 AND stock>0 ORDER BY id FOR UPDATE", [$metric, (int)$total['n']]) as $item) {
        $id = (int)$item['id'];
        if (one('SELECT id FROM farm_claim WHERE user_id=? AND item_id=? AND milestone_auto=1 LIMIT 1', [$userId,$id])) continue;
        write("INSERT INTO farm_claim (user_id,item_id,title,cash_pkr,cost,status,reason,created_at,milestone_auto) VALUES (?,?,?,?,0,'pending',?,?,1)",
            [$userId,$id,$item['title'],$item['cash_pkr'],sprintf('Verified milestone: %d %s', (int)$item['milestone_target'], $metric),utc_now()]);
        $claimId=(int)db()->lastInsertId();
        write('UPDATE farm_prize SET stock=stock-1 WHERE id=?', [$id]);
        notice($userId, "Prize request #{$claimId} is awaiting staff review.");
    }
}

function reward_image_url(int $prizeId, string $revision): string
{
    return url_for("/api/rewards/items/{$prizeId}/image/") . '?v=' . rawurlencode($revision);
}

function reward_items(bool $forStaff): array
{
    $sql = 'SELECT p.id, p.title, p.category, p.description, p.cash_pkr, p.cost, p.stock, p.active, p.milestone_metric, p.milestone_target,
                   i.revision AS image_revision, i.alt AS image_alt
              FROM farm_prize p
              LEFT JOIN farm_prizeimage i ON i.prize_id = p.id';
    $sql .= $forStaff ? ' ORDER BY p.id LIMIT 200' : ' WHERE p.active = 1 ORDER BY p.cost, p.id LIMIT 200';
    $items = rows($sql);
    foreach ($items as &$item) {
        $item['id'] = (int)$item['id'];
        $item['cost'] = (int)$item['cost'];
        $item['cash_pkr'] = $item['cash_pkr'] === null ? null : (int)$item['cash_pkr'];
        $item['stock'] = (int)$item['stock'];
        $item['milestone_target'] = (int)$item['milestone_target'];
        $item['active'] = (bool)$item['active'];
        $item['image_url'] = $item['image_revision'] ? reward_image_url($item['id'], $item['image_revision']) : null;
        $item['image_alt'] = $item['image_alt'] ?: '';
        unset($item['image_revision']);
    }
    unset($item);
    return $items;
}

function reward_claim_rows(?int $customerId): array
{
    $sql = 'SELECT c.id, c.user_id, c.title, c.cash_pkr, c.cost, c.status, c.created_at, c.reason';
    if ($customerId !== null) {
        $claims = rows($sql . ' FROM farm_claim c WHERE c.user_id = ? ORDER BY c.id DESC LIMIT 100', [$customerId]);
    } else {
        $sql .= ', COALESCE(u.username, \'\') AS username FROM farm_claim c LEFT JOIN auth_user u ON u.id = c.user_id';
        $claims = array_merge(
            rows($sql . " WHERE c.status IN ('pending','approved') ORDER BY CASE WHEN c.status = 'pending' THEN 0 ELSE 1 END, c.id LIMIT 100"),
            rows($sql . " WHERE c.status NOT IN ('pending','approved') ORDER BY c.id DESC LIMIT 100")
        );
    }
    foreach ($claims as &$claim) {
        $claim['id'] = (int)$claim['id'];
        $claim['user_id'] = (int)$claim['user_id'];
        $claim['cost'] = (int)$claim['cost'];
        $claim['cash_pkr'] = $claim['cash_pkr'] === null ? null : (int)$claim['cash_pkr'];
        $claim['created_at'] = iso($claim['created_at']);
    }
    unset($claim);
    return $claims;
}

function reward_auth_account(int $userId, bool $lock = false): array
{
    $account = one('SELECT * FROM farm_account WHERE user_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$userId]);
    if ($account === null) {
        reject('Customer rewards account not found.', 404);
    }
    return $account;
}

function reward_customer_catalog(): never
{
    $userId = (int)actor()['id'];
    $account = reward_auth_account($userId);
    $ledger = rows('SELECT delta, reason, created_at FROM farm_rewardentry WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$userId]);
    foreach ($ledger as &$event) {
        $event['delta'] = (int)$event['delta'];
        $event['created_at'] = iso($event['created_at']);
    }
    unset($event);
    respond(['points' => (int)$account['points_balance'], 'items' => reward_items(false), 'claims' => reward_claim_rows($userId), 'ledger' => $ledger]);
}

function reward_customer_claim(): never
{
    $userId = (int)actor()['id'];
    $itemId = integer(body(), 'item_id', 1, 9007199254740991);
    $claimId = tx(function () use ($userId, $itemId): int {
        $account = reward_auth_account($userId, true);
        $item = one('SELECT * FROM farm_prize WHERE id = ? AND active = 1 FOR UPDATE', [$itemId]);
        if (!$item) {
            reject('Prize not found.', 404);
        }
        if ($item['milestone_metric'] !== 'points') reject('This prize is requested automatically from verified farm activity.', 409);
        if ((int)$item['stock'] < 1) {
            reject('This prize is out of stock.', 409);
        }
        $cost = (int)$item['cost'];
        if ($cost < 1 || (int)$account['points_balance'] < $cost) {
            reject('Not enough reward points.', 409);
        }
        if (one("SELECT id FROM farm_claim WHERE user_id = ? AND item_id = ? AND status IN ('pending','approved') LIMIT 1", [$userId, $itemId])) {
            reject('This prize already has a claim in progress.', 409);
        }
        write(
            'INSERT INTO farm_claim (user_id, item_id, title, cash_pkr, cost, status, reason, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $itemId, $item['title'], $item['cash_pkr'], $cost, 'pending', '', utc_now()]
        );
        $claimId = (int)db()->lastInsertId();
        write('UPDATE farm_prize SET stock = stock - 1 WHERE id = ?', [$itemId]);
        reward_post_points($account, -$cost, "Points reserved for prize claim #{$claimId}");
        notice($userId, "Prize claim #{$claimId} is awaiting staff review.");
        return $claimId;
    });
    respond(['id' => $claimId], 201);
}

function reward_staff_item(): never
{
    actor(true);
    $data = body();
    $title = sval($data, 'title', 100);
    $description = sval($data, 'description', 500, false);
    $category = sval($data, 'category', 60, false) ?: 'Farm prizes';
    $metric = $data['milestone_metric'] ?? null;
    if ($metric !== null && !in_array($metric, ['points','hens','eggs'], true)) reject('Invalid milestone metric.');
    $target = in_array($metric, ['hens','eggs'], true) ? integer($data,'milestone_target',1,10000000) : 0;
    $cost = $target ? 0 : integer($data, 'cost', 1, 10000000);
    $cash = isset($data['cash_pkr']) ? integer($data, 'cash_pkr', 1, 10000000) : null;
    $stock = integer($data, 'stock', 0, 10000000);
    if (!is_bool($data['active'] ?? null)) {
        reject('Set whether the prize is active.');
    }
    $active = (int)$data['active'];
    $id = isset($data['id']) ? integer($data, 'id', 1, 9007199254740991) : null;
    $id = tx(function () use ($title, $description, $category, $cost, $stock, $active, $id, $cash, $data, $metric, $target): int {
        if ($id === null) {
            write('INSERT INTO farm_prize (title, description, category, cash_pkr, cost, stock, active, milestone_metric, milestone_target) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$title, $description, $category, $cash, $cost, $stock, $active, $metric ?? 'points', $target]);
            return (int)db()->lastInsertId();
        }
        $previous = one('SELECT cash_pkr,milestone_metric,milestone_target,cost FROM farm_prize WHERE id = ? FOR UPDATE', [$id]);
        if (!$previous) {
            reject('Prize not found.', 404);
        }
        $cash = array_key_exists('cash_pkr', $data) ? $cash : $previous['cash_pkr'];
        $finalMetric = $metric ?? $previous['milestone_metric'];
        $finalTarget = $metric === null ? (int)$previous['milestone_target'] : $target;
        write('UPDATE farm_prize SET title=?,description=?,category=?,cash_pkr=?,cost=?,stock=?,active=?,milestone_metric=?,milestone_target=? WHERE id=?',
            [$title, $description, $category, $cash, $finalMetric==='points'?$cost:0, $stock, $active, $finalMetric, $finalTarget, $id]);
        return $id;
    });
    respond(['id' => $id]);
}

function reward_staff_decide(int $claimId): never
{
    $staff = actor(true);
    $staffId = (int)$staff['id'];
    $data = body();
    $decision = sval($data, 'decision', 12);
    $reason = sval($data, 'reason', 240);
    if (!in_array($decision, ['approved', 'fulfilled', 'rejected'], true)) {
        reject('Invalid prize decision.');
    }
    tx(function () use ($claimId, $decision, $reason, $staffId, $staff): void {
        $row = one('SELECT user_id, item_id FROM farm_claim WHERE id = ?', [$claimId]);
        if (!$row) {
            reject('Prize claim not found.', 404);
        }
        $userId = (int)$row['user_id'];
        $itemId = (int)$row['item_id'];
        // Preserve customer claim lock ordering: account -> prize -> claim.
        $account = reward_auth_account($userId, true);
        $item = one('SELECT id FROM farm_prize WHERE id = ? FOR UPDATE', [$itemId]);
        $claim = one('SELECT cost, cash_pkr, status FROM farm_claim WHERE id = ? FOR UPDATE', [$claimId]);
        $requiredStatus = $decision === 'fulfilled' ? 'approved' : 'pending';
        if (!$item || !$claim || $claim['status'] !== $requiredStatus) {
            reject($decision === 'fulfilled' ? 'Approve the prize claim before recording delivery.' : 'Only pending prize claims can be approved or rejected.', 409);
        }
        if ($decision === 'fulfilled') {
            if ($claim['cash_pkr'] !== null && !has_capability($staff, 'finance')) {
                reject('Cash payout recording requires an administrator with both operations and finance access.', 403);
            }
            // Keep the original approver, decision time and review note intact.
            write('UPDATE farm_claim SET status = ? WHERE id = ?', [$decision, $claimId]);
            audit_entry($userId, $staffId, 'prize_fulfilled', "Prize claim #{$claimId} delivered: {$reason}");
        } else {
            write('UPDATE farm_claim SET status = ?, reason = ?, decided_at = ?, decided_by_id = ? WHERE id = ?',
                [$decision, $reason, utc_now(), $staffId, $claimId]);
            audit_entry($userId, $staffId, 'prize_'.$decision, "Prize claim #{$claimId} {$decision}");
        }
        if ($decision === 'rejected') {
            write('UPDATE farm_prize SET stock = stock + 1 WHERE id = ?', [$itemId]);
            if ((int)$claim['cost'] > 0) reward_post_points($account, (int)$claim['cost'], "Points released for prize claim #{$claimId}", $staffId);
        }
        notice($userId, "Prize claim #{$claimId} was {$decision}.");
    });
    respond(['ok' => true]);
}

function reward_staff_points(int $userId): never
{
    $staffId = (int)actor(true)['id'];
    $data = body();
    $delta = integer($data, 'delta', -100000, 100000);
    $reason = sval($data, 'reason', 300);
    if ($delta === 0) {
        reject('Adjustment cannot be zero.');
    }
    tx(function () use ($userId, $delta, $reason, $staffId): void {
        $account = one('SELECT a.* FROM farm_account a INNER JOIN auth_user u ON a.user_id = u.id WHERE a.user_id = ? AND u.is_staff = 0 FOR UPDATE', [$userId]);
        if (!$account) {
            reject('Customer rewards account not found.', 404);
        }
        reward_post_points($account, $delta, $reason, $staffId);
        notice($userId, sprintf('Staff recorded a non-cash reward points adjustment of %+d.', $delta));
    });
    respond(['ok' => true]);
}

function reward_prize_image(int $prizeId): never
{
    $user = actor();
    $sql = 'SELECT i.data, i.revision FROM farm_prizeimage i INNER JOIN farm_prize p ON p.id = i.prize_id WHERE i.prize_id = ?';
    $row = one($sql . (empty($user['is_staff']) ? ' AND p.active = 1' : ''), [$prizeId]);
    if (!$row || (array_key_exists('v', $_GET) && $_GET['v'] !== $row['revision'])) {
        reject('Image not found.', 404);
    }
    $bytes = is_resource($row['data']) ? stream_get_contents($row['data']) : $row['data'];
    if (!is_string($bytes) || $bytes === '') {
        reject('Image not found.', 404);
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: inline');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}

function reward_staff_image(int $prizeId): never
{
    $staffId = (int)actor(true)['id'];
    rate_limit('prize-image', 35);
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
    if ($contentType === 'application/json') {
        if ((body()['remove'] ?? null) !== true) {
            reject('Invalid image action.');
        }
        tx(function () use ($prizeId): void {
            if (!one('SELECT id FROM farm_prize WHERE id = ? FOR UPDATE', [$prizeId])) {
                reject('Prize not found.', 404);
            }
            write('DELETE FROM farm_prizeimage WHERE prize_id = ?', [$prizeId]);
        });
        respond(['image_url' => null, 'image_alt' => '']);
    }
    if ($contentType !== 'multipart/form-data') {
        reject('Attach a JPG, PNG or WebP image.', 415);
    }
    if (!one('SELECT id FROM farm_prize WHERE id = ?', [$prizeId])) {
        reject('Prize not found.', 404);
    }
    if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
        reject('Choose a JPG, PNG or WebP image.');
    }
    $alt = sval($_POST, 'image_alt', 140, false);
    $bytes = sanitize_image($_FILES['image']);
    $revision = bin2hex(random_bytes(16));
    $alt = tx(function () use ($prizeId, $staffId, $alt, $bytes, $revision): string {
        $item = one('SELECT title FROM farm_prize WHERE id = ? FOR UPDATE', [$prizeId]);
        if (!$item) {
            reject('Prize not found.', 404);
        }
        $text = $alt !== '' ? $alt : $item['title'];
        // Bind the normalized JPEG as binary, not text, for PDO with utf8mb4.
        $statement = db()->prepare('INSERT INTO farm_prizeimage (data, revision, alt, updated_at, prize_id, updated_by_id)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE data = VALUES(data), revision = VALUES(revision), alt = VALUES(alt),
            updated_at = VALUES(updated_at), updated_by_id = VALUES(updated_by_id)');
        $statement->bindValue(1, $bytes, PDO::PARAM_LOB);
        $statement->bindValue(2, $revision);
        $statement->bindValue(3, $text);
        $statement->bindValue(4, utc_now());
        $statement->bindValue(5, $prizeId, PDO::PARAM_INT);
        $statement->bindValue(6, $staffId, PDO::PARAM_INT);
        $statement->execute();
        return $text;
    });
    respond(['image_url' => reward_image_url($prizeId, $revision), 'image_alt' => $alt]);
}

/** Return false for paths belonging to another module; otherwise emit matching response. */
function reward_route(string $method, string $path): bool
{
    $p = rtrim($path, '/');
    if ($p === '/api/rewards') {
        if ($method !== 'GET') reject('Method not allowed.', 405);
        reward_customer_catalog();
    }
    if ($p === '/api/rewards/claim') {
        if ($method !== 'POST') reject('Method not allowed.', 405);
        reward_customer_claim();
    }
    if ($p === '/api/staff/rewards') {
        if ($method !== 'GET') reject('Method not allowed.', 405);
        $staffUser=actor(true);
        respond(['items' => reward_items(true), 'claims' => has_capability($staffUser,'operations') ? reward_claim_rows(null) : []]);
    }
    if ($p === '/api/staff/rewards/items') {
        if ($method !== 'POST') reject('Method not allowed.', 405);
        reward_staff_item();
    }
    $routes = [
        ['#^/api/staff/rewards/claims/([1-9][0-9]{0,15})$#D', 'POST', 'reward_staff_decide'],
        ['#^/api/staff/users/([1-9][0-9]{0,15})/points$#D', 'POST', 'reward_staff_points'],
        ['#^/api/rewards/items/([1-9][0-9]{0,15})/image$#D', 'GET', 'reward_prize_image'],
        ['#^/api/staff/rewards/items/([1-9][0-9]{0,15})/image$#D', 'POST', 'reward_staff_image'],
    ];
    foreach ($routes as [$regex, $allowed, $handler]) {
        if (preg_match($regex, $p, $m)) {
            if ($method !== $allowed) reject('Method not allowed.', 405);
            $id = (int)$m[1];
            if ($id > 9007199254740991) reject('Record not found.', 404);
            $handler($id);
        }
    }
    return false;
}
