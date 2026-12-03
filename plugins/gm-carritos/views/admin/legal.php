<?php
/**
 * AIFEC — GM abandoned carts: lo legal; la cláusula para copiar y a quién se escribe.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var array<string,mixed> $values
 * @var string              $consent_default
 * @var string              $purpose_default
 * @var string              $clause
 * @var bool                $can
 */

declare(strict_types=1);

use Aifec\Admin\Admin;

$checks = [
    'newsletter' => [t('Send to registered customers who accepted your news?'), ''],
    'checkbox' => [t('Ask for permission during checkout with a discreet box?'), t('Only those who tick it are written to. Recommended.')],
    'legitimate' => [t('Send to EVERY user, also to those who gave no explicit permission'), t('It relies on legitimate interest (art. 6.1.f GDPR). Check it with your adviser before switching it on.')],
];
?>
<div class="af-alert af-alert-warn" role="status"><span><?= e(t('Reminders of unfinished purchases are commercial communications. Before switching the plugin on: 1) publish the clause below in your privacy policy; 2) link that policy from the footer; 3) choose here who is written to. The recommended setting is: yes, yes, no.')) ?></span></div>
<div class="af-card">
    <div class="af-card-head"><h2><?= e(t('Clause for your privacy policy')) ?></h2></div>
    <div class="af-card-body">
        <textarea class="af-textarea" rows="16" readonly data-gmc-clause aria-label="<?= e(t('Clause for your privacy policy')) ?>"><?= e($clause) ?></textarea>
        <p class="af-hint"><?= e(t('Fill in the gaps between square brackets and have it checked: it describes what the plugin does with the current settings, it is not legal advice.')) ?></p>
        <div class="af-form-actions">
            <button type="button" class="af-btn" data-gmc-copy data-gmc-done="<?= e(t('Copied to the clipboard')) ?>" data-gmc-fail="<?= e(t('It could not be copied. Select it by hand.')) ?>"><?= e(t('Copy text')) ?></button>
            <span class="af-muted" role="status" data-gmc-copied></span>
        </div>
    </div>
</div>
<form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/legal')) ?>">
    <?= Admin::tokenField(app()) ?>
    <div class="af-card">
        <div class="af-card-head"><h2><?= e(t('Who is written to?')) ?></h2></div>
        <div class="af-card-body af-stack">
<?php foreach ($checks as $key => $meta) : ?>
            <div class="af-field">
                <label class="af-check">
                    <input type="checkbox" name="<?= e($key) ?>" value="1"<?= attrs(['checked' => !empty($values[$key]), 'disabled' => !$can, 'data-af-confirm-on' => $key === 'legitimate' ? t('People who have not given their permission will receive emails. Switch it on?') : null]) ?>>
                    <span><?= e($meta[0]) ?></span>
                </label>
<?php if ($meta[1] !== '') : ?>
                <p class="af-hint"><?= e($meta[1]) ?></p>
<?php endif; ?>
            </div>
<?php endforeach; ?>
        </div>
    </div>
    <div class="af-card">
        <div class="af-card-head"><h2><?= e(t('Texts shown to the buyer')) ?></h2></div>
        <div class="af-card-body af-stack">
            <div class="af-field">
                <label class="af-label" for="gmc-consent"><?= e(t('Text of the permission box')) ?></label>
                <input class="af-input" type="text" id="gmc-consent" name="consent_text" maxlength="300" value="<?= e((string) $values['consent_text']) ?>" placeholder="<?= e($consent_default) ?>"<?= attrs(['disabled' => !$can]) ?>>
                <p class="af-hint"><?= e(t('Leave it empty to use the standard text in each language.')) ?></p>
            </div>
            <div class="af-field">
                <label class="af-label" for="gmc-purpose"><?= e(t('Notice about the purpose')) ?></label>
                <textarea class="af-textarea" id="gmc-purpose" name="purpose_notice" rows="3" maxlength="500" placeholder="<?= e($purpose_default) ?>"<?= attrs(['disabled' => !$can]) ?>><?= e((string) $values['purpose_notice']) ?></textarea>
            </div>
            <div class="af-field">
                <label class="af-label" for="gmc-privacy"><?= e(t('Address of the privacy policy')) ?></label>
                <input class="af-input" type="text" id="gmc-privacy" name="privacy_url" maxlength="300" value="<?= e((string) $values['privacy_url']) ?>" inputmode="url"<?= attrs(['disabled' => !$can]) ?>>
                <p class="af-hint"><?= e(t('Empty: the page of the store whose title mentions privacy or data is used.')) ?></p>
            </div>
        </div>
    </div>
<?php if ($can) : ?>
    <div class="af-form-actions">
        <button type="submit" class="af-btn af-btn-primary"><?= e(t('Save legal settings')) ?></button>
    </div>
<?php endif; ?>
</form>
<?php $this->push('admin.foot', '<script src="' . e(app()->url()->asset('m', 'gm-carritos', 'admin.js')) . '" defer></script>'); ?>
