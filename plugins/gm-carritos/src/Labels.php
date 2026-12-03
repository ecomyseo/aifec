<?php
/**
 * AIFEC — GM abandoned carts: cómo se llaman en el panel los estados y los motivos que se guardan como códigos.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

final class Labels
{
    public static function reason(string $code): string
    {
        $labels = [
            'invalid_email' => t('The email is missing or not valid.'),
            'unsubscribed' => t('The email has unsubscribed.'),
            'no_permission' => t('There is no permission to write to this email.'),
            'ordered' => t('This cart has already become an order.'),
            'ordered_recently' => t('This email has placed an order in the last 30 days.'),
            'empty' => t('The cart is empty or worth nothing.'),
            'silenced' => t('This shop does not send anything out at the moment.'),
            'closed' => t('The cart was already closed.'),
            'late' => t('It was too late to send it.'),
            'interrupted' => t('The sending was interrupted.'),
            'seed_expired' => t('Its time had already passed when the cart was imported.'),
            'mail_failed' => t('The email could not be sent.'),
            'error' => t('Unexpected error: see the log.'),
            'not_found' => t('The cart no longer exists.'),
            'superseded' => t('A newer cart of the same email replaces it.'),
            'idle' => t('No activity for too long.'),
            'test_email_invalid' => t('Test mode is on without a valid test address.'),
            'recently_contacted' => t('Already contacted in the last 90 days.'),
            'switched_off' => t('The plugin was switched off.'),
            'no_key' => t('The WhatsApp key is missing.'),
            'no_phone' => t('There is no phone with at least 9 digits.'),
            'not_in_allowed_list' => t('This shop only writes to the numbers on its allowed list.'),
            'unreachable' => t('The messaging service did not answer.'),
            'unauthorized_bad_key' => t('The WhatsApp key is not valid.'),
            'quota_or_inactive' => t('The messaging account is inactive or out of quota.'),
            'whatsapp_not_connected' => t('WhatsApp is not connected in the messaging service.'),
            'rate_limited' => t('Too many messages in a short time.'),
            'send_error' => t('The messaging service could not send it.'),
        ];

        return isset($labels[$code]) ? $labels[$code] : $code;
    }

    /** El resultado del WhatsApp que acompaña a un correo. */
    public static function whatsapp(string $code): string
    {
        $labels = [
            'sent' => t('WhatsApp sent.'),
            'failed' => t('The WhatsApp could not be sent: see the log.'),
            'wa_disabled' => t('WhatsApp is switched off.'),
            'wrong_stage' => t('WhatsApp goes with another stage.'),
            'no_phone' => t('WhatsApp not sent: there is no phone.'),
            'no_consent' => t('WhatsApp not sent: there is no permission for this channel.'),
            'test_mode' => t('WhatsApp is never sent in test mode.'),
            'outside_window' => t('WhatsApp not sent: more than 24 hours have passed.'),
            'duplicate' => t('The WhatsApp of this stage had already been sent.'),
        ];

        return isset($labels[$code]) ? $labels[$code] : $code;
    }

    /** @return array{0:string,1:string} texto y tono de la insignia */
    public static function sendStatus(string $status): array
    {
        $labels = [
            'pending' => [t('Pending'), 'info'],
            'sending' => [t('Sending'), 'info'],
            'queued' => [t('Queued'), 'info'],
            'held' => [t('Held'), 'warn'],
            'sent' => [t('Sent'), 'ok'],
            'skipped' => [t('Not sent'), 'warn'],
            'expired' => [t('Expired'), 'warn'],
            'failed' => [t('Failed'), 'bad'],
        ];

        return isset($labels[$status]) ? $labels[$status] : [$status, 'info'];
    }

    /** @return array{0:string,1:string} */
    public static function cartStatus(string $status): array
    {
        $labels = [
            'active' => [t('Active'), 'info'],
            'recovered' => [t('Recovered'), 'ok'],
            'closed' => [t('Closed'), 'warn'],
        ];

        return isset($labels[$status]) ? $labels[$status] : [$status, 'info'];
    }

    /** @return array{0:string,1:string} */
    public static function permission(string $code): array
    {
        $labels = [
            'accepted' => [t('Accepted'), 'ok'],
            'rejected' => [t('Rejected'), 'bad'],
            'newsletter' => [t('Newsletter'), 'info'],
            'unsubscribed' => [t('Unsubscribed'), 'bad'],
            'unknown' => [t('Unknown'), 'warn'],
        ];

        return isset($labels[$code]) ? $labels[$code] : [$code, 'info'];
    }

    /** @return array<string,string> código del diseño y su nombre */
    public static function designs(): array
    {
        return [
            'auto' => t('Automatic (chosen by cart)'),
            'hero_visual' => t('Hero image'),
            'grid_catalog' => t('Catalogue grid'),
            'single_focus' => t('Single product'),
            'editorial' => t('Editorial'),
            'minimal_text' => t('Minimal text'),
            'bold_promo' => t('Bold'),
            'soft_card' => t('Soft card'),
            'dark_mode' => t('Dark'),
            'magazine' => t('Magazine'),
            'polaroid' => t('Polaroid'),
        ];
    }

    /** @return array<string,string> */
    public static function stages(): array
    {
        return [
            '8' => t('8 hours (gentle reminder)'),
            '24' => t('24 hours (social proof)'),
            '48' => t('48 hours (objections)'),
            '72' => t('72 hours (last one, no discount)'),
            'winback' => t('Customer win-back'),
        ];
    }
}
