<?php
/**
 * AIFEC — GM abandoned carts: las plantillas de correo del plugin.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Gm\Carritos\Mails;

$sample = [
    'subject' => 'Your cart is waiting',
    'preheader' => 'We have kept it for you.',
    'headline' => 'You left something behind',
    'body' => "Hi,\n\nYour cart is still here whenever you want it.",
    'cta' => 'Back to my cart',
    'design' => 'editorial',
    'lines' => [['name' => 'Sample product', 'ref' => 'PREVIEW', 'qty' => 1, 'price' => 1990, 'price_text' => '19.90 €', 'image' => '', 'url' => '#']],
    'faqs' => [],
    'restore_url' => '#',
    'unsubscribe_url' => '#',
    'privacy_url' => '#',
    'ai' => false,
    'lang' => 'en',
    'winback' => false,
];

return [
    Mails::TEMPLATE => [
        'marketing' => true,
        'own_unsubscribe' => true,
        'subject' => '{subject}',
        'view' => 'gm-carritos::emails/recovery',
        'system' => false,
        'sensitive' => false,
        'description' => 'Reminder of an abandoned cart',
        'sample' => $sample,
    ],
    Mails::WINBACK => [
        'marketing' => true,
        'own_unsubscribe' => true,
        'subject' => '{subject}',
        'view' => 'gm-carritos::emails/recovery',
        'system' => false,
        'sensitive' => false,
        'description' => 'Message to a customer who has not bought for a while',
        'sample' => ['winback' => true, 'lines' => [], 'headline' => 'It has been a while', 'cta' => 'Visit the store'] + $sample,
    ],
];
