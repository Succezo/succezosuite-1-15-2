<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/appearance.php';
$document='<!DOCTYPE html><html lang="en"><head><title>Example</title></head><body><main>Saved content</main></body></html>';
$result=appearance_document($document);
if (!str_contains($result,'/js/appearance.js') || !str_contains($result,'/css/appearance.css') || !str_contains($result,'data-appearance-controls')) throw new RuntimeException('Complete documents must receive the shared appearance system');
if (appearance_document($result)!==$result) throw new RuntimeException('Appearance decoration must be idempotent');
foreach (['{"html":"<head>Not a document</head>"}','<div>Fragment</div>','<?xml version="1.0"?><urlset/>','binary data'] as $other) if (appearance_document($other)!==$other) throw new RuntimeException('Non-document responses must remain unchanged');
$admin=str_replace('<main>',appearance_controls().'<main>',$document);
if (substr_count(appearance_document($admin),'data-appearance-controls')!==1) throw new RuntimeException('Shared headers must not receive a duplicate floating control');
echo "PASS 7 appearance document, response preservation and control deduplication checks\n";
