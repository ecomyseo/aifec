<?php
/**
 * AIFEC — GM abandoned carts: los textos de cada etapa, el diseño, la vista previa, el correo de prueba y las preguntas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * @var string                                         $lang
 * @var string[]                                       $languages
 * @var array<string,array<string,string>>             $texts
 * @var array<string,array<int,array{0:string,1:string}>> $faqs
 * @var bool                                           $faq_on
 * @var string                                         $design
 * @var string                                         $preview
 * @var string                                         $email
 * @var bool                                           $can
 */

declare(strict_types=1);

use Aifec\Admin\Admin;
use Gm\Carritos\Content;
use Gm\Carritos\Labels;

$stages = Labels::stages();
$fields = [
    'subject' => [t('Subject'), t('40 to 60 characters recommended.')],
    'preheader' => [t('Preheader'), t('The line seen next to the subject; 80 to 130 characters.')],
    'headline' => [t('Headline'), ''],
    'body' => [t('Body'), t('{shop} is replaced by the name of the store. Separate paragraphs with an empty line.')],
    'cta' => [t('Button text'), ''],
];
$self = app()->url()->plain('/admin/gm-carritos/plantillas');
?>
<?php if (count($languages) > 1) : ?>
<form method="get" action="<?= e($self) ?>" class="af-toolbar">
    <label class="af-label" for="gmc-lang"><?= e(t('Language')) ?></label>
    <select class="af-select" id="gmc-lang" name="lang">
<?php foreach ($languages as $code) : ?>
        <option value="<?= e($code) ?>"<?= attrs(['selected' => $code === $lang]) ?>><?= e($code) ?></option>
<?php endforeach; ?>
    </select>
    <button type="submit" class="af-btn"><?= e(t('Change language')) ?></button>
</form>
<?php endif; ?>
<p class="af-muted"><?= e(t('Edit the base text of each stage. With the AI on, it personalises it for each cart; with it off, it is sent as written.')) ?></p>
<form method="post" action="<?= e($self) ?>" data-gmc-form data-gmc-preview="<?= e(app()->url()->plain('/admin/gm-carritos/vista')) ?>">
    <?= Admin::tokenField(app()) ?>
    <input type="hidden" name="lang" value="<?= e($lang) ?>">
    <div class="af-card">
        <div class="af-card-head"><h2><?= e(t('Design')) ?></h2></div>
        <div class="af-card-body af-cluster">
<?php foreach (Labels::designs() as $code => $name) : ?>
            <label class="af-check"><input type="radio" name="design" value="<?= e($code) ?>"<?= attrs(['checked' => $code === $design, 'disabled' => !$can]) ?>> <span><?= e($name) ?></span></label>
<?php endforeach; ?>
        </div>
    </div>
    <div class="af-grid">
        <div class="af-col-6">
            <div class="af-card">
                <div class="af-card-body" data-gmc-tabs>
                    <div class="af-tabs" role="tablist" data-af-tabs data-af-active="gmc8">
<?php foreach ($stages as $step => $label) : ?>
                        <button type="button" class="af-tab" role="tab" data-af-tab="gmc<?= e((string) $step) ?>" data-gmc-step="<?= e((string) $step) ?>" aria-selected="<?= e((string) $step === '8' ? 'true' : 'false') ?>"><?= e($label) ?></button>
<?php endforeach; ?>
                    </div>
<?php foreach ($stages as $step => $label) : ?>
                    <div class="af-tabpanel" role="tabpanel" data-af-panel="gmc<?= e((string) $step) ?>" data-gmc-panel="<?= e((string) $step) ?>"<?= attrs(['hidden' => (string) $step !== '8']) ?>>
<?php foreach ($fields as $field => $meta) : ?>
<?php
    $id = 'gmc-' . $step . '-' . $field;
    $name = 'texts[' . $step . '][' . $field . ']';
    $value = (string) ($texts[(string) $step][$field] ?? '');
    $limit = Content::LIMITS[$field];
?>
                        <div class="af-field">
                            <label class="af-label" for="<?= e($id) ?>"><?= e($meta[0]) ?></label>
<?php if ($field === 'body') : ?>
                            <textarea class="af-textarea" id="<?= e($id) ?>" name="<?= e($name) ?>" data-gmc-field="<?= e($field) ?>" rows="8" maxlength="<?= (int) $limit ?>"<?= attrs(['readonly' => !$can]) ?>><?= e($value) ?></textarea>
<?php else : ?>
                            <input class="af-input" type="text" id="<?= e($id) ?>" name="<?= e($name) ?>" data-gmc-field="<?= e($field) ?>" value="<?= e($value) ?>" maxlength="<?= (int) $limit ?>"<?= attrs(['readonly' => !$can]) ?>>
<?php endif; ?>
<?php if ($meta[1] !== '') : ?>
                            <p class="af-hint"><?= e($meta[1]) ?></p>
<?php endif; ?>
                        </div>
<?php endforeach; ?>
                    </div>
<?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="af-col-6">
            <div class="af-card">
                <div class="af-card-head"><h2><?= e(t('Preview')) ?></h2></div>
                <div class="af-card-body">
                    <iframe sandbox srcdoc="<?= e($preview) ?>" class="af-frame" style="height:640px" title="<?= e(t('Preview')) ?>" data-gmc-frame></iframe>
                </div>
            </div>
        </div>
    </div>
<?php if ($can) : ?>
    <div class="af-form-actions">
        <button type="submit" class="af-btn af-btn-primary"><?= e(t('Save texts and design')) ?></button>
    </div>
<?php endif; ?>
</form>
<?php if ($can) : ?>
<div class="af-card">
    <div class="af-card-head"><h2><?= e(t('Send a test email')) ?></h2></div>
    <div class="af-card-body">
        <form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/prueba')) ?>" class="af-toolbar">
            <?= Admin::tokenField(app()) ?>
            <input type="hidden" name="lang" value="<?= e($lang) ?>">
            <label class="af-label" for="gmc-test-step"><?= e(t('Stage')) ?></label>
            <select class="af-select" id="gmc-test-step" name="step">
<?php foreach ($stages as $step => $label) : ?>
                <option value="<?= e((string) $step) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
            </select>
            <label class="af-label" for="gmc-test-design"><?= e(t('Design')) ?></label>
            <select class="af-select" id="gmc-test-design" name="design">
<?php foreach (Labels::designs() as $code => $name) : ?>
                <option value="<?= e($code) ?>"<?= attrs(['selected' => $code === $design]) ?>><?= e($name) ?></option>
<?php endforeach; ?>
            </select>
            <label class="af-label" for="gmc-test-email"><?= e(t('Email')) ?></label>
            <input class="af-input" type="email" id="gmc-test-email" name="email" value="<?= e($email) ?>" required>
            <button type="submit" class="af-btn"><?= e(t('Send test')) ?></button>
        </form>
        <p class="af-hint"><?= e(t('The test uses the saved texts and sample products.')) ?></p>
    </div>
</div>
<?php endif; ?>
<div class="af-card">
    <div class="af-card-head"><h2><?= e(t('Frequent questions inside the email')) ?></h2></div>
    <div class="af-card-body">
<?php if (!$faq_on) : ?>
        <p class="af-muted"><?= e(t('They are switched off in the settings.')) ?></p>
<?php endif; ?>
        <div class="af-tabs" role="tablist" data-af-tabs data-af-active="gmcq8">
<?php foreach (array_keys($faqs) as $step) : ?>
            <button type="button" class="af-tab" role="tab" data-af-tab="gmcq<?= (int) $step ?>" aria-selected="<?= e((int) $step === 8 ? 'true' : 'false') ?>"><?= (int) $step ?> h</button>
<?php endforeach; ?>
        </div>
<?php foreach ($faqs as $step => $list) : ?>
        <div class="af-tabpanel" role="tabpanel" data-af-panel="gmcq<?= (int) $step ?>"<?= attrs(['hidden' => (int) $step !== 8]) ?>>
            <form method="post" action="<?= e(app()->url()->plain('/admin/gm-carritos/preguntas')) ?>">
                <?= Admin::tokenField(app()) ?>
                <input type="hidden" name="lang" value="<?= e($lang) ?>">
                <input type="hidden" name="step" value="<?= (int) $step ?>">
<?php for ($i = 0; $i < Content::FAQ_PER_STEP; ++$i) : ?>
                <div class="af-grid">
                    <div class="af-col-4">
                        <input class="af-input" type="text" name="faq[<?= (int) $i ?>][q]" maxlength="120" value="<?= e((string) ($list[$i][0] ?? '')) ?>" aria-label="<?= e(t('Question {n}', ['n' => $i + 1])) ?>" placeholder="<?= e(t('Question {n}', ['n' => $i + 1])) ?>"<?= attrs(['readonly' => !$can]) ?>>
                    </div>
                    <div class="af-col-8">
                        <input class="af-input" type="text" name="faq[<?= (int) $i ?>][a]" maxlength="240" value="<?= e((string) ($list[$i][1] ?? '')) ?>" aria-label="<?= e(t('Answer {n}', ['n' => $i + 1])) ?>" placeholder="<?= e(t('Answer {n}', ['n' => $i + 1])) ?>"<?= attrs(['readonly' => !$can]) ?>>
                    </div>
                </div>
<?php endfor; ?>
<?php if ($can) : ?>
                <div class="af-form-actions">
                    <button type="submit" class="af-btn af-btn-primary" name="action" value="save"><?= e(t('Save questions')) ?></button>
                    <button type="submit" class="af-btn" name="action" value="all" data-af-confirm="<?= e(t('These questions will replace those of every stage. Continue?')) ?>"><?= e(t('Apply to every stage')) ?></button>
<?php if ((int) $step !== 24) : ?>
                    <button type="submit" class="af-btn af-btn-ghost" name="action" value="copy24" data-af-confirm="<?= e(t('The questions of this stage will be replaced by those of 24 hours. Continue?')) ?>"><?= e(t('Copy from 24 hours')) ?></button>
<?php endif; ?>
                </div>
<?php endif; ?>
            </form>
        </div>
<?php endforeach; ?>
    </div>
</div>
<?php $this->push('admin.foot', '<script src="' . e(app()->url()->asset('m', 'gm-carritos', 'admin.js')) . '" defer></script>'); ?>
