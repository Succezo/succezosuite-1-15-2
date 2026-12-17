<?php
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

final class ResourceNotFound extends DomainException {}

/** Explicit context for trusted CLI jobs; browser callers must use their own principal. */
function resource_owner_id(?string $ownerId = null): string {
    if ($ownerId === null) return (string)require_auth()['id'];
    if ($ownerId === '') throw new InvalidArgumentException('Owner context required');
    if (PHP_SAPI !== 'cli' && $ownerId !== (string)require_auth()['id']) throw new ResourceNotFound('Resource not found');
    return $ownerId;
}

function require_owned_record(PDO $pdo, string $table, string $id, string $ownerId): array {
    if (!in_array($table, ['customers','products','categories','suppliers','invoices','shipments'], true)) throw new InvalidArgumentException('Unsupported resource');
    $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE id=? AND admin_id=?");
    $stmt->execute([$id, $ownerId]);
    $row = $stmt->fetch();
    if (!$row) throw new ResourceNotFound('Resource not found');
    return $row;
}
