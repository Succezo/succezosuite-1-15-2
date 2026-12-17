<?php
declare(strict_types=1);

/** Publication is a human editorial action. Provenance belongs with the saved content. */
function assert_publication(PDO $pdo, string $id, string $owner, array $changes = []): void
{
    $q = $pdo->prepare('SELECT * FROM landing_pages WHERE id=? AND admin_id=? AND deleted_at IS NULL');
    $q->execute([$id,$owner]);
    $saved = $q->fetch();
    if (!$saved) throw new DomainException('Page not found');
    $page = array_replace($saved, $changes);
    if (trim($page['title'] ?? '') === '' || !preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D', $page['slug'] ?? '')) throw new DomainException('Provide a title and a lowercase page slug');
    $q = $pdo->prepare('SELECT id FROM landing_pages WHERE slug=? AND id<>? AND deleted_at IS NULL LIMIT 1');
    $q->execute([$page['slug'],$id]);
    if ($q->fetchColumn()) throw new DomainException('Choose a unique page slug');
    $blocks = is_array($page['blocks']) ? $page['blocks'] : json_decode($page['blocks'] ?? '[]', true);
    if (!$blocks) throw new DomainException('Add page content before publishing');
    $theme = is_array($page['theme']) ? $page['theme'] : json_decode($page['theme'] ?? '{}', true);
    $provenance = $theme['content_provenance'] ?? [];
    if (($provenance['source'] ?? '') === 'ai') {
        if (empty($provenance['human_reviewed']) || empty($provenance['sources'])) throw new DomainException('Review AI-assisted content and record supporting sources before publishing');
        $text = json_encode($blocks, JSON_UNESCAPED_UNICODE);
        if (preg_match('/\b(?:lorem ipsum|insert (?:text|content)|as an ai language model)\b/i', $text)) throw new DomainException('Replace placeholder text before publishing');
        $q = $pdo->prepare("SELECT blocks FROM landing_pages WHERE id<>? AND status='published' AND deleted_at IS NULL");
        $q->execute([$id]);
        foreach ($q as $other) if (json_encode(json_decode($other['blocks'], true), JSON_UNESCAPED_UNICODE) === $text) throw new DomainException('AI-assisted duplicate content needs an original editorial contribution');
    }
}
