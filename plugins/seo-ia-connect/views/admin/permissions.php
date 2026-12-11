<?php
/**
 * AIFEC — SEO IA Connect: qué puede cambiar la plataforma. Solo se decide aquí, en la tienda.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,string> $permissions
 * @var bool                 $stopped
 * @var bool                 $can
 * @var int                  $limit
 * @var int                  $today
 */

declare(strict_types=1);

use Aifec\Admin\Admin;
use Plugins\SeoIaConnect\Config;

$types = ['producto' => t('Product'), 'categoria' => t('Category'), 'marca' => t('Brand'), 'cms' => t('Page or post')];
$names = [
    'meta_title' => t('Meta title'), 'meta_description' => t('Meta description'), 'name' => t('Name'),
    'description_short' => t('Summary'), 'description' => t('Description'), 'legend' => t('Image alternative text'),
    'tags' => t('Tags'), 'link_rewrite' => t('Address (URL)'), 'redirect' => t('Redirection'), 'content' => t('Content'),
];
$modes = ['blocked' => t('Blocked'), 'suggest' => t('Only suggest'), 'approve' => t('Apply what I approve'), 'auto' => t('Apply automatically')];
?>
<form method="post" action="<?= e(app()->url()->plain('/admin/seo-ia-connect/permisos')) ?>">
    <?= Admin::tokenField(app()) ?>
    <div class="af-card"><div class="af-card-body">
        <p><label><input type="checkbox" name="stop" value="1"<?= attrs(['checked' => $stopped, 'disabled' => !$can]) ?>> <?= e(t('Total stop: apply nothing')) ?></label></p>
        <label class="af-label" for="sic-limit"><?= e(t('Maximum changes per day (0 = no limit)')) ?></label>
        <input class="af-input" type="number" id="sic-limit" name="daily_limit" min="0" max="10000" value="<?= e((string) $limit) ?>"<?= attrs(['disabled' => !$can]) ?>>
        <p class="af-small"><?= e(t('Applied today: {count}', ['count' => (string) $today])) ?></p>
    </div></div>
    <div class="af-table-wrap">
    <table class="af-table">
        <thead><tr><th><?= e(t('Item')) ?></th><th><?= e(t('Field')) ?></th><th><?= e(t('Permission')) ?></th></tr></thead>
        <tbody>
        <?php foreach (Config::FIELDS as $type => $fields) : ?>
            <?php foreach ($fields as $field => $writable) : ?>
            <tr>
                <td><?= e($types[$type]) ?></td>
                <td><?= e($names[$field]) ?></td>
                <td>
                    <?php if (!$writable) : ?>
                    <span class="af-small"><?= e(t('Blocked: AIFEC has no safe way to write it.')) ?></span>
                    <?php else : ?>
                    <select class="af-select" name="<?= e('p_' . $type . '_' . $field) ?>" aria-label="<?= e($types[$type] . ': ' . $names[$field]) ?>"<?= attrs(['disabled' => !$can]) ?>>
                        <?php foreach ($modes as $mode => $label) : ?>
                        <option value="<?= e($mode) ?>"<?= attrs(['selected' => $permissions[$type . '.' . $field] === $mode]) ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php if ($can) : ?><p><button type="submit" class="af-btn af-btn-primary"><?= e(t('Save')) ?></button></p><?php endif; ?>
</form>
