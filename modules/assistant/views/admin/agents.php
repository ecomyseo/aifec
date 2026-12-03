<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * Las compras de los programas: hasta dónde llegan y dónde fallan.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $report lo que da AgentReport::build()
 * @var int[]               $periods
 */

declare(strict_types=1);

use Aifec\Modules\Assistant\AgentLog;

$app = app();
$base = $app->url()->plain('/admin/assistant/agents');
$percent = static function (float $rate) use ($app): string {
    return $app->i18n()->number($rate, 1);
};
$steps = [
    'search' => t('Searches'),
    'cart' => t('Carts with a product'),
    'review' => t('Orders reviewed'),
    'code' => t('Buyer code accepted'),
    'order' => t('Orders placed'),
    'paid' => t('Orders paid'),
];
$doors = ['mcp' => t('MCP server'), 'api' => t('REST API'), 'links' => t('Buying links'), 'search' => t('Search for programs')];
$agents = ['chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'gemini' => 'Gemini', 'perplexity' => 'Perplexity', 'copilot' => 'Copilot', 'script' => t('Script or library'), 'browser' => t('Browser'), 'other' => t('Other'), 'unknown' => t('Not identified')];
$groups = [
    ['title' => t('Errors by tool'), 'head' => t('Tool'), 'rows' => $report['tools'], 'names' => []],
    ['title' => t('Errors by program'), 'head' => t('Program'), 'rows' => $report['agents'], 'names' => $agents],
    ['title' => t('Errors by entry door'), 'head' => t('Door'), 'rows' => $report['doors'], 'names' => $doors],
    ['title' => t('Errors with and without key'), 'head' => t('Key'), 'rows' => $report['keys'], 'names' => ['0' => t('Without key'), '1' => t('With key')]],
];
?>
<p>
<?php foreach ($periods as $period) : ?>
    <a class="af-btn af-btn-sm<?= (int) $report['days'] === $period ? ' af-btn-primary' : '' ?>" href="<?= e($base . '?days=' . $period) ?>"<?= (int) $report['days'] === $period ? ' aria-current="page"' : '' ?>><?= e(t('{days} days', ['days' => $period])) ?></a>
<?php endforeach; ?>
</p>
<?php if ((int) $report['calls'] === 0) : ?>
<div class="af-empty">
    <h3><?= e(t('No program has called the shop in this period')) ?></h3>
    <p><?= e(t('Calls from assistants and other programs appear here as they arrive.')) ?></p>
</div>
<?php else : ?>
<div class="af-stack">
<section class="af-stack">
    <h2><?= e(t('How far purchases get')) ?></h2>
    <div class="af-grid">
<?php foreach ($steps as $step => $label) : ?>
        <div class="af-col-4"><div class="af-card"><div class="af-stat">
            <div class="af-stat-label"><?= e($label) ?></div>
            <div class="af-stat-value" data-step="<?= e($step) ?>"><?= (int) $report['funnel'][$step] ?></div>
        </div></div></div>
<?php endforeach; ?>
    </div>
    <p class="af-muted"><?= e(t('Searches are counted one by one; the other steps count carts or sessions. A program with a key that may create orders does not need the buyer code.')) ?></p>
    <p><strong><?= e(t('{errors} errors in {calls} calls: {rate} per 100 calls.', ['errors' => (int) $report['errors'], 'calls' => (int) $report['calls'], 'rate' => $percent((float) $report['rate'])])) ?></strong></p>
</section>
<div class="af-grid">
<?php foreach ($groups as $group) : ?>
    <section class="af-col-6">
        <h2><?= e($group['title']) ?></h2>
        <div class="af-table-wrap">
            <table class="af-table">
                <thead><tr><th><?= e($group['head']) ?></th><th class="af-num"><?= e(t('Calls')) ?></th><th class="af-num"><?= e(t('Errors')) ?></th><th class="af-num"><?= e(t('Per 100 calls')) ?></th></tr></thead>
                <tbody>
<?php foreach ($group['rows'] as $row) : ?>
                    <tr>
                        <td><?= e((string) ($group['names'][$row['name']] ?? $row['name'])) ?></td>
                        <td class="af-num"><?= (int) $row['calls'] ?></td>
                        <td class="af-num"><?= (int) $row['errors'] ?></td>
                        <td class="af-num"><?= e($percent((float) $row['rate'])) ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach; ?>
</div>
<section>
    <h2><?= e(t('First tool that fails in each purchase')) ?></h2>
<?php if ($report['first'] === []) : ?>
    <p><?= e(t('No purchase has had an error.')) ?></p>
<?php else : ?>
    <div class="af-table-wrap">
        <table class="af-table">
            <thead><tr><th><?= e(t('Tool')) ?></th><th class="af-num"><?= e(t('Purchases')) ?></th></tr></thead>
            <tbody>
<?php foreach ($report['first'] as $tool => $count) : ?>
                <tr><td><?= e((string) $tool) ?></td><td class="af-num"><?= (int) $count ?></td></tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
</section>
<?php if ($report['common'] !== []) : ?>
<section>
    <h2><?= e(t('Most repeated errors')) ?></h2>
    <div class="af-table-wrap">
        <table class="af-table">
            <thead><tr><th><?= e(t('Tool')) ?></th><th><?= e(t('Reason')) ?></th><th class="af-num"><?= e(t('Times')) ?></th></tr></thead>
            <tbody>
<?php foreach ($report['common'] as $row) : ?>
                <tr><td><?= e((string) $row['tool']) ?></td><td><?= e((string) $row['error']) ?></td><td class="af-num"><?= (int) $row['n'] ?></td></tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
</div>
<?php endif; ?>
<p class="af-muted"><?= e(t('No address, browser or searched words are stored. The records are deleted after {days} days.', ['days' => AgentLog::KEEP_DAYS])) ?></p>
