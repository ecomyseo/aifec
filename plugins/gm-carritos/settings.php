<?php
/**
 * AIFEC — GM abandoned carts: ajustes. Las claves de pestaña llevan las iniciales del plugin y las de ajuste, su zona. El
 * diseño y los textos se tocan en su pantalla, y los permisos, en la de aviso legal.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

$hour = ['type' => 'number', 'width' => 'sm'];

return [
    'title' => 'Abandoned carts',
    'description' => 'Reminders by email and WhatsApp for unfinished purchases, and customer win-back',
    'icon' => 'cart',
    'cap' => 'gm-carritos.manage',
    'help' => "Before switching it on, add the legal notice to your privacy policy: the Legal and permissions screen writes it for you.\nIt starts switched off. When you switch it on, only carts touched from that moment on are noted: older carts are never written to.\nReminders go out 8, 24, 48 and 72 hours after the last activity in the cart, within the sending hours.\nThe cron of the site must be running: without it nothing is sent.",
    'tabs' => [
        'gcageneral' => ['label' => 'General', 'fields' => [
            'gm_carritos.enabled' => ['type' => 'toggle', 'label' => 'Recover abandoned carts', 'hint' => 'Switch it on once the legal notice is published. Switching it off cancels everything that was scheduled.', 'default' => false],
            'gm_carritos.use_ai' => ['type' => 'toggle', 'label' => 'Let the AI write the text of each reminder', 'hint' => 'It needs the AI of the store to be configured. Without it, your own texts are used.', 'default' => true],
            'gm_carritos.faq' => ['type' => 'toggle', 'label' => 'Add frequent questions to the emails', 'default' => true],
            'gm_carritos.testing' => ['type' => 'heading', 'label' => 'Test mode'],
            'gm_carritos.test_mode' => ['type' => 'toggle', 'label' => 'Test mode', 'hint' => 'Every email goes to the test address instead of the customer, and no WhatsApp is sent.', 'default' => false],
            'gm_carritos.test_email' => ['type' => 'email', 'label' => 'Test address', 'default' => '', 'rules' => 'max:190', 'width' => 'md'],
        ]],
        'gcaschedule' => ['label' => 'Stages and schedule', 'fields' => [
            'gm_carritos.stage_8' => ['type' => 'toggle', 'label' => 'Reminder after 8 hours', 'hint' => 'At least 8 hours after the last activity in the cart.', 'default' => true],
            'gm_carritos.stage_24' => ['type' => 'toggle', 'label' => 'Reminder after 24 hours', 'default' => true],
            'gm_carritos.stage_48' => ['type' => 'toggle', 'label' => 'Reminder after 48 hours', 'default' => true],
            'gm_carritos.stage_72' => ['type' => 'toggle', 'label' => 'Reminder after 72 hours', 'default' => true],
            'gm_carritos.day_start' => $hour + ['label' => 'Send from this hour', 'default' => 8, 'rules' => 'int|min:0|max:23'],
            'gm_carritos.day_end' => $hour + ['label' => 'Send until this hour', 'default' => 21, 'rules' => 'int|min:1|max:24'],
            'gm_carritos.holidays' => ['type' => 'text', 'label' => 'Days without sending', 'hint' => 'Month-day or year-month-day, separated by commas. Good Friday and Easter Sunday and Monday are always skipped.', 'default' => '01-01,01-06,05-01,08-15,10-12,11-01,12-06,12-08,12-25', 'rules' => 'max:600'],
            'gm_carritos.throttle' => ['type' => 'number', 'label' => 'Reminders per run', 'hint' => 'The sending task runs every 5 minutes.', 'default' => 30, 'rules' => 'int|min:1|max:500', 'width' => 'sm'],
        ]],
        'gcamail' => ['label' => 'Emails', 'fields' => [
            'gm_carritos.reply_to' => ['type' => 'email', 'label' => 'Reply-to address', 'hint' => 'Empty: the one of the store.', 'default' => '', 'rules' => 'max:190', 'width' => 'md'],
            'gm_carritos.brand_color' => ['type' => 'color', 'label' => 'Button and heading colour', 'default' => '#2563eb'],
            'gm_carritos.brand_text' => ['type' => 'color', 'label' => 'Text colour on the button', 'default' => '#ffffff'],
            'gm_carritos.track_opens' => ['type' => 'toggle', 'label' => 'Record whether the emails are opened', 'hint' => 'It adds a small image to each reminder. Say so in your privacy policy.', 'default' => false],
        ]],
        'gcawinback' => ['label' => 'Customer win-back', 'fields' => [
            'gm_carritos.winback' => ['type' => 'toggle', 'label' => 'Write to customers who have not ordered again', 'hint' => 'Only customers who accept your news, and only counted from orders paid once this is on.', 'default' => false],
            'gm_carritos.winback_days' => ['type' => 'number', 'label' => 'Days after the last paid order', 'default' => 60, 'rules' => 'int|min:30|max:180', 'width' => 'sm'],
        ]],
        'gcawhatsapp' => ['label' => 'WhatsApp', 'fields' => [
            'gm_carritos.wa_enabled' => ['type' => 'toggle', 'label' => 'Also send one reminder by WhatsApp', 'hint' => 'It goes through mensajero.gmartos.es, right after the email of the chosen stage.', 'default' => false],
            'gm_carritos.wa_key' => ['type' => 'secret', 'label' => 'Key of mensajero.gmartos.es', 'hint' => 'It is stored encrypted and never shown again.', 'default' => ''],
            'gm_carritos.wa_consent' => ['type' => 'toggle', 'label' => 'Only with the WhatsApp box of the checkout ticked', 'hint' => 'Recommended. A phone number in the order form is not a permission to write by WhatsApp.', 'default' => true],
            'gm_carritos.wa_step' => ['type' => 'select', 'label' => 'Stage that also goes by WhatsApp', 'options' => ['8' => 'After 8 hours', '24' => 'After 24 hours', '48' => 'After 48 hours', '72' => 'After 72 hours'], 'default' => '24'],
            'gm_carritos.wa_text' => ['type' => 'textarea', 'label' => 'Message', 'hint' => 'Empty: the standard message. You can use {first_name}, {shop_name}, {cart_url} and {cart_total}.', 'default' => '', 'rules' => 'max:900'],
        ]],
        'gcadata' => ['label' => 'Data', 'fields' => [
            'gm_carritos.retention_days' => ['type' => 'number', 'label' => 'Days the data of finished carts is kept', 'hint' => 'The history of the win-back emails is kept at least 90 days. Unsubscriptions are never deleted.', 'default' => 90, 'rules' => 'int|min:7|max:730', 'width' => 'sm'],
        ]],
    ],
];
