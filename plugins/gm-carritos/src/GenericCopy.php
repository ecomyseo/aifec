<?php
/**
 * AIFEC — GM abandoned carts: los textos de serie de cada recordatorio, en siete idiomas, y los rótulos del correo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

final class GenericCopy
{
    public const LANGS = ['es', 'en', 'fr', 'it', 'de', 'pt', 'ca'];

    public const FIELDS = ['subject', 'preheader', 'headline', 'body', 'cta'];

    private const LABELS = [
        'es' => [
            'our_store' => 'Nuestra tienda', 'also' => 'También en tu carrito', 'more_one' => 'y {n} artículo más',
            'more_many' => 'y {n} artículos más', 'faq' => 'Preguntas frecuentes', 'unsubscribe' => 'Darse de baja',
            'privacy' => 'Privacidad', 'reminder' => 'Recordatorio', 'subject' => 'Tu carrito te espera',
            'cta' => 'Volver al carrito', 'visit' => 'Ir a la tienda', 'why' => 'Recibes este correo por un carrito que dejaste a medias.',
            'why_winback' => 'Recibes este correo porque aceptaste nuestras novedades.', 'ai' => 'Texto redactado con ayuda de IA',
            'wa' => 'Hola {first_name}, dejaste productos en tu carrito de {shop_name}. Termina tu compra aquí: {cart_url}',
        ],
        'en' => [
            'our_store' => 'Our store', 'also' => 'Also in your cart', 'more_one' => 'and {n} more item',
            'more_many' => 'and {n} more items', 'faq' => 'Frequent questions', 'unsubscribe' => 'Unsubscribe',
            'privacy' => 'Privacy', 'reminder' => 'Reminder', 'subject' => 'Your cart is waiting',
            'cta' => 'Back to my cart', 'visit' => 'Visit the store', 'why' => 'You receive this email because of a cart you left unfinished.',
            'why_winback' => 'You receive this email because you accepted our news.', 'ai' => 'Text written with the help of AI',
            'wa' => 'Hi {first_name}, you left some products in your cart at {shop_name}. Finish your purchase here: {cart_url}',
        ],
        'fr' => [
            'our_store' => 'Notre boutique', 'also' => 'Aussi dans votre panier', 'more_one' => 'et {n} article de plus',
            'more_many' => 'et {n} articles de plus', 'faq' => 'Questions fréquentes', 'unsubscribe' => 'Se désabonner',
            'privacy' => 'Confidentialité', 'reminder' => 'Rappel', 'subject' => 'Votre panier vous attend',
            'cta' => 'Revenir au panier', 'visit' => 'Aller à la boutique', 'why' => 'Vous recevez cet e-mail à cause d’un panier non terminé.',
            'why_winback' => 'Vous recevez cet e-mail parce que vous avez accepté nos actualités.', 'ai' => 'Texte rédigé avec l’aide d’une IA',
            'wa' => 'Bonjour {first_name}, vous avez laissé des produits dans votre panier chez {shop_name}. Terminez votre achat ici : {cart_url}',
        ],
        'it' => [
            'our_store' => 'Il nostro negozio', 'also' => 'Anche nel tuo carrello', 'more_one' => 'e {n} altro articolo',
            'more_many' => 'e altri {n} articoli', 'faq' => 'Domande frequenti', 'unsubscribe' => 'Annulla iscrizione',
            'privacy' => 'Privacy', 'reminder' => 'Promemoria', 'subject' => 'Il tuo carrello ti aspetta',
            'cta' => 'Torna al carrello', 'visit' => 'Vai al negozio', 'why' => 'Ricevi questa e-mail per un carrello lasciato a metà.',
            'why_winback' => 'Ricevi questa e-mail perché hai accettato le nostre novità.', 'ai' => 'Testo scritto con l’aiuto dell’IA',
            'wa' => 'Ciao {first_name}, hai lasciato dei prodotti nel carrello di {shop_name}. Completa l’acquisto qui: {cart_url}',
        ],
        'de' => [
            'our_store' => 'Unser Shop', 'also' => 'Auch in deinem Warenkorb', 'more_one' => 'und {n} weiterer Artikel',
            'more_many' => 'und {n} weitere Artikel', 'faq' => 'Häufige Fragen', 'unsubscribe' => 'Abmelden',
            'privacy' => 'Datenschutz', 'reminder' => 'Erinnerung', 'subject' => 'Dein Warenkorb wartet',
            'cta' => 'Zurück zum Warenkorb', 'visit' => 'Zum Shop', 'why' => 'Du erhältst diese E-Mail wegen eines nicht abgeschlossenen Warenkorbs.',
            'why_winback' => 'Du erhältst diese E-Mail, weil du unseren Neuigkeiten zugestimmt hast.', 'ai' => 'Text mit Hilfe von KI erstellt',
            'wa' => 'Hallo {first_name}, du hast Produkte in deinem Warenkorb bei {shop_name} gelassen. Schließe deinen Einkauf hier ab: {cart_url}',
        ],
        'pt' => [
            'our_store' => 'A nossa loja', 'also' => 'Também no seu carrinho', 'more_one' => 'e mais {n} artigo',
            'more_many' => 'e mais {n} artigos', 'faq' => 'Perguntas frequentes', 'unsubscribe' => 'Cancelar subscrição',
            'privacy' => 'Privacidade', 'reminder' => 'Lembrete', 'subject' => 'O seu carrinho espera por si',
            'cta' => 'Voltar ao carrinho', 'visit' => 'Ir à loja', 'why' => 'Recebe este e-mail por um carrinho que deixou a meio.',
            'why_winback' => 'Recebe este e-mail porque aceitou as nossas novidades.', 'ai' => 'Texto redigido com ajuda de IA',
            'wa' => 'Olá {first_name}, deixou produtos no seu carrinho em {shop_name}. Termine a compra aqui: {cart_url}',
        ],
        'ca' => [
            'our_store' => 'La nostra botiga', 'also' => 'També al teu cistell', 'more_one' => 'i {n} article més',
            'more_many' => 'i {n} articles més', 'faq' => 'Preguntes freqüents', 'unsubscribe' => 'Donar-se de baixa',
            'privacy' => 'Privacitat', 'reminder' => 'Recordatori', 'subject' => 'El teu cistell t’espera',
            'cta' => 'Tornar al cistell', 'visit' => 'Anar a la botiga', 'why' => 'Reps aquest correu per un cistell que vas deixar a mitges.',
            'why_winback' => 'Reps aquest correu perquè vas acceptar les nostres novetats.', 'ai' => 'Text redactat amb ajuda d’IA',
            'wa' => 'Hola {first_name}, has deixat productes al teu carretó de {shop_name}. Acaba la compra aquí: {cart_url}',
        ],
    ];

    /** Preguntas de serie: solo lo que es cierto en cualquier tienda. En otros idiomas no hay ninguna hasta que se escriban. */
    private const FAQS = [
        'es' => [
            8 => [
                ['¿Cuánto cuesta el envío?', 'Lo verás en la caja antes de pagar, según tu dirección.'],
                ['¿Puedo devolver el pedido?', 'Las condiciones de devolución están en la tienda.'],
                ['¿Cómo se paga?', 'Las formas de pago disponibles se muestran en la caja.'],
                ['¿Se me reservan los productos?', 'No: el carrito se guarda, pero las existencias pueden cambiar.'],
            ],
            24 => [
                ['¿Cuándo llega?', 'El plazo depende del envío que elijas en la caja.'],
                ['¿Y si no me gusta?', 'Consulta en la tienda las condiciones de devolución.'],
                ['¿Necesitas ayuda?', 'Responde a este correo y te contestamos.'],
            ],
            48 => [
                ['¿Tienes dudas con el producto?', 'Responde a este correo antes de comprar.'],
                ['¿Compatibilidad, talla o medidas?', 'Mira la ficha del producto o pregúntanos respondiendo a este correo.'],
            ],
            72 => [
                ['¿Por qué recibo este correo?', 'Es el último recordatorio de este carrito.'],
                ['¿Hay descuento?', 'No: este recordatorio no incluye descuentos.'],
                ['¿Cómo me doy de baja?', 'Con el enlace «Darse de baja» al final del correo.'],
            ],
        ],
        'en' => [
            8 => [
                ['How much is shipping?', 'You will see it at checkout, before paying, according to your address.'],
                ['Can I return my order?', 'The return conditions are available in the store.'],
                ['How can I pay?', 'The available payment methods are shown at checkout.'],
                ['Are the products reserved for me?', 'No: the cart is saved, but stock may change.'],
            ],
            24 => [
                ['When will it arrive?', 'Delivery time depends on the shipping option you choose at checkout.'],
                ['What if I do not like it?', 'Check the return conditions in the store.'],
                ['Need help?', 'Reply to this email and we will answer.'],
            ],
            48 => [
                ['Any doubts about the product?', 'Reply to this email before buying.'],
                ['Compatibility, size or measurements?', 'See the product page or ask us by replying to this email.'],
            ],
            72 => [
                ['Why am I getting this email?', 'It is the last reminder about this cart.'],
                ['Is there a discount?', 'No: this reminder does not include discounts.'],
                ['How do I unsubscribe?', 'With the “Unsubscribe” link at the end of the email.'],
            ],
        ],
    ];

    public static function lang(string $iso): string
    {
        $iso = strtolower(substr($iso, 0, 2));

        return in_array($iso, self::LANGS, true) ? $iso : 'es';
    }

    /** @return array{subject:string,preheader:string,headline:string,body:string,cta:string} el texto de una etapa, con sus comodines sin sustituir */
    public static function cart(string $lang, int $step): array
    {
        $all = self::cartLibrary();
        $bucket = $all[self::lang($lang)];

        return isset($bucket[$step]) ? $bucket[$step] : $bucket[8];
    }

    /** @return array{subject:string,preheader:string,headline:string,body:string,cta:string} */
    public static function winback(string $lang): array
    {
        $all = self::winbackLibrary();

        return $all[self::lang($lang)];
    }

    /**
     * Pone la tienda y el primer producto en los cinco textos. Sin producto, desaparece la frase entre {if_first} y {/if_first}.
     *
     * @param array<string,string> $copy
     *
     * @return array<string,string>
     */
    public static function fill(array $copy, string $shop, string $first): array
    {
        $out = [];
        foreach (self::FIELDS as $field) {
            $text = isset($copy[$field]) ? (string) $copy[$field] : '';
            $text = $first !== ''
                ? str_replace(['{if_first}', '{/if_first}'], '', $text)
                : (string) preg_replace('/\{if_first\}.*?\{\/if_first\}/s', '', $text);
            $out[$field] = strtr($text, ['{shop}' => $shop, '{first_product}' => $first]);
        }

        return $out;
    }

    public static function label(string $lang, string $key): string
    {
        $bucket = self::LABELS[self::lang($lang)];

        return isset($bucket[$key]) ? $bucket[$key] : '';
    }

    /** @return array<int,array{0:string,1:string}> pregunta y respuesta */
    public static function faqs(string $lang, int $step): array
    {
        $lang = self::lang($lang);

        return isset(self::FAQS[$lang][$step]) ? self::FAQS[$lang][$step] : [];
    }

    /** @return array<string,array<int,array<string,string>>> */
    private static function cartLibrary(): array
    {
        $data = [
            'es' => [
                8 => [
                    'subject' => 'Tu carrito te está esperando',
                    'preheader' => 'Hemos guardado tus productos por si quieres terminar la compra cuando te venga bien.',
                    'headline' => '¿Te quedó algo a medias?',
                    'body' => "Hola,\n\nHemos guardado tu carrito en {shop}. Puedes retomarlo en un clic.{if_first} Sigue disponible {first_product} y el resto de productos que añadiste.{/if_first}\n\nSi tienes cualquier duda sobre los productos, envío o devoluciones, responde a este correo y te ayudamos.",
                    'cta' => 'Volver al carrito',
                ],
                24 => [
                    'subject' => 'Tu selección sigue disponible',
                    'preheader' => 'Cuando quieras, retoma tu compra en {shop}.',
                    'headline' => 'Sigue ahí, listo para ti',
                    'body' => "Han pasado 24 horas y tu carrito sigue guardado en {shop}.\n\nTrabajamos con devoluciones sencillas y atención cercana. Cuando lo tengas claro, vuelve cuando quieras.",
                    'cta' => 'Retomar mi compra',
                ],
                48 => [
                    'subject' => '¿Te ayudamos con algo del carrito?',
                    'preheader' => 'Tiempos de envío, talla, devoluciones... cuéntanos y resolvemos.',
                    'headline' => '¿Tienes alguna duda?',
                    'body' => "Si dudas con el envío, la talla, la compatibilidad o las devoluciones, contesta a este correo y te respondemos rápido.\n\nTu carrito en {shop} sigue disponible cuando lo necesites.",
                    'cta' => 'Continuar mi compra',
                ],
                72 => [
                    'subject' => 'Último aviso sobre tu carrito',
                    'preheader' => 'Este es el último recordatorio. Sin descuentos ni regalos, solo información clara.',
                    'headline' => 'Cerramos el recordatorio',
                    'body' => "Este es el último mensaje que te enviaremos sobre este carrito en {shop}.\n\nNo incluye descuentos, ni regalos, ni envíos gratis: simplemente queremos respetar tu tiempo y avisarte de que tu selección seguirá ahí si decides volver.\n\nSi prefieres no recibir más correos como este, puedes darte de baja con un solo clic al final del email.",
                    'cta' => 'Ver mi carrito',
                ],
            ],
            'en' => [
                8 => [
                    'subject' => 'Your cart is waiting for you',
                    'preheader' => 'We saved your items so you can finish whenever it suits you.',
                    'headline' => 'Did you leave something behind?',
                    'body' => "Hi,\n\nWe saved your cart at {shop}. You can pick it up in one click.{if_first} {first_product} and the other items you added are still available.{/if_first}\n\nIf you have any questions about the products, shipping or returns, just reply to this email.",
                    'cta' => 'Back to my cart',
                ],
                24 => [
                    'subject' => 'Your selection is still available',
                    'preheader' => 'Pick up where you left off at {shop} whenever you want.',
                    'headline' => 'Still here, ready for you',
                    'body' => "It's been 24 hours and your cart at {shop} is still saved.\n\nWe offer easy returns and personal support. Come back whenever you're ready.",
                    'cta' => 'Resume my order',
                ],
                48 => [
                    'subject' => 'Need help with anything?',
                    'preheader' => 'Shipping times, sizing, returns — tell us and we will sort it out.',
                    'headline' => 'Any questions?',
                    'body' => "If you have doubts about shipping, sizing, compatibility or returns, just reply and we will get back to you fast.\n\nYour cart at {shop} is still available whenever you need it.",
                    'cta' => 'Continue my order',
                ],
                72 => [
                    'subject' => 'Final reminder about your cart',
                    'preheader' => 'Last reminder. No discounts, no gifts — just clear information.',
                    'headline' => 'Closing this reminder',
                    'body' => "This is the last email we will send about this cart at {shop}.\n\nNo discounts, no gifts, no free shipping: we just want to respect your time and let you know your selection will still be there if you decide to come back.\n\nIf you'd rather not receive emails like this, you can unsubscribe with a single click at the bottom of this email.",
                    'cta' => 'See my cart',
                ],
            ],
            'fr' => [
                8 => [
                    'subject' => 'Votre panier vous attend',
                    'preheader' => 'Nous avons gardé vos articles pour quand vous serez prêt.',
                    'headline' => 'Vous avez laissé quelque chose ?',
                    'body' => "Bonjour,\n\nNous avons sauvegardé votre panier sur {shop}. Vous pouvez le retrouver en un clic.{if_first} {first_product} et les autres articles sont toujours disponibles.{/if_first}\n\nSi vous avez la moindre question, répondez à cet email.",
                    'cta' => 'Retourner au panier',
                ],
                24 => [
                    'subject' => 'Votre sélection est toujours disponible',
                    'preheader' => 'Reprenez quand vous voulez sur {shop}.',
                    'headline' => 'Toujours là, prêt pour vous',
                    'body' => "24 heures se sont écoulées et votre panier sur {shop} est toujours sauvegardé.\n\nRetours simples et accompagnement personnel. Revenez quand vous voulez.",
                    'cta' => 'Reprendre ma commande',
                ],
                48 => [
                    'subject' => 'Besoin d\'aide ?',
                    'preheader' => 'Livraison, taille, retours — dites-nous et nous nous occupons de tout.',
                    'headline' => 'Une question ?',
                    'body' => "Pour toute question sur la livraison, la taille, la compatibilité ou les retours, répondez à cet email — nous revenons vers vous rapidement.\n\nVotre panier sur {shop} reste disponible.",
                    'cta' => 'Continuer ma commande',
                ],
                72 => [
                    'subject' => 'Dernier rappel concernant votre panier',
                    'preheader' => 'Dernier rappel. Sans remise, sans cadeau — juste une information claire.',
                    'headline' => 'Nous clôturons ce rappel',
                    'body' => "C'est le dernier message que nous enverrons concernant ce panier sur {shop}.\n\nPas de remise, pas de cadeau, pas de livraison gratuite : nous souhaitons simplement respecter votre temps et vous informer que votre sélection vous attendra si vous décidez de revenir.\n\nVous pouvez vous désinscrire en un clic en bas de cet email.",
                    'cta' => 'Voir mon panier',
                ],
            ],
            'it' => [
                8 => [
                    'subject' => 'Il tuo carrello ti aspetta',
                    'preheader' => 'Abbiamo salvato i tuoi prodotti per quando vorrai concludere.',
                    'headline' => 'Hai lasciato qualcosa?',
                    'body' => "Ciao,\n\nAbbiamo salvato il tuo carrello su {shop}. Puoi riprenderlo con un clic.{if_first} {first_product} e gli altri articoli sono ancora disponibili.{/if_first}\n\nPer qualsiasi domanda su prodotti, spedizione o resi, rispondi a questa email.",
                    'cta' => 'Torna al carrello',
                ],
                24 => [
                    'subject' => 'La tua selezione è ancora disponibile',
                    'preheader' => 'Riprendi quando vuoi su {shop}.',
                    'headline' => 'Ancora qui, pronto per te',
                    'body' => "Sono passate 24 ore e il tuo carrello su {shop} è ancora salvato.\n\nResi semplici e supporto dedicato. Torna quando vuoi.",
                    'cta' => 'Riprendi il mio ordine',
                ],
                48 => [
                    'subject' => 'Possiamo aiutarti?',
                    'preheader' => 'Spedizione, taglia, resi — dicci come possiamo aiutarti.',
                    'headline' => 'Hai dei dubbi?',
                    'body' => "Per qualsiasi dubbio su spedizione, taglia, compatibilità o resi, rispondi a questa email — ti risponderemo subito.\n\nIl tuo carrello su {shop} è ancora disponibile.",
                    'cta' => 'Continua il mio ordine',
                ],
                72 => [
                    'subject' => 'Ultimo promemoria sul tuo carrello',
                    'preheader' => 'Ultimo promemoria. Senza sconti né regali, solo informazioni chiare.',
                    'headline' => 'Chiudiamo il promemoria',
                    'body' => "Questo è l'ultimo messaggio che ti invieremo riguardo a questo carrello su {shop}.\n\nNessuno sconto, nessun regalo, nessuna spedizione gratuita: vogliamo solo rispettare il tuo tempo e informarti che la tua selezione resterà disponibile se decidi di tornare.\n\nPuoi disiscriverti con un solo clic in fondo a questa email.",
                    'cta' => 'Vedi il mio carrello',
                ],
            ],
            'de' => [
                8 => [
                    'subject' => 'Dein Warenkorb wartet auf dich',
                    'preheader' => 'Wir haben deine Artikel gespeichert.',
                    'headline' => 'Hast du etwas vergessen?',
                    'body' => "Hallo,\n\nWir haben deinen Warenkorb bei {shop} gespeichert. Mit einem Klick kannst du weitermachen.{if_first} {first_product} und die anderen Artikel sind weiterhin verfügbar.{/if_first}\n\nFragen zu Produkten, Versand oder Rückgabe? Antworte einfach auf diese E-Mail.",
                    'cta' => 'Zurück zum Warenkorb',
                ],
                24 => [
                    'subject' => 'Deine Auswahl ist noch verfügbar',
                    'preheader' => 'Mach jederzeit bei {shop} weiter.',
                    'headline' => 'Immer noch da, bereit für dich',
                    'body' => "24 Stunden sind vergangen und dein Warenkorb bei {shop} ist weiterhin gespeichert.\n\nEinfache Rückgabe und persönlicher Support. Komm zurück, wann immer du möchtest.",
                    'cta' => 'Bestellung fortsetzen',
                ],
                48 => [
                    'subject' => 'Brauchst du Hilfe?',
                    'preheader' => 'Versand, Größe, Rückgabe — sag uns Bescheid.',
                    'headline' => 'Hast du Fragen?',
                    'body' => "Bei Fragen zu Versand, Größe, Kompatibilität oder Rückgabe einfach auf diese E-Mail antworten — wir melden uns schnell zurück.\n\nDein Warenkorb bei {shop} bleibt verfügbar.",
                    'cta' => 'Bestellung fortsetzen',
                ],
                72 => [
                    'subject' => 'Letzte Erinnerung an deinen Warenkorb',
                    'preheader' => 'Letzte Erinnerung. Kein Rabatt, kein Geschenk — nur klare Information.',
                    'headline' => 'Wir schließen die Erinnerung',
                    'body' => "Das ist die letzte E-Mail, die wir zu diesem Warenkorb bei {shop} senden.\n\nKein Rabatt, kein Geschenk, kein Gratisversand: Wir respektieren deine Zeit und teilen dir mit, dass deine Auswahl weiterhin verfügbar bleibt, falls du zurückkommen möchtest.\n\nDu kannst dich mit einem Klick am Ende dieser E-Mail abmelden.",
                    'cta' => 'Mein Warenkorb',
                ],
            ],
            'pt' => [
                8 => [
                    'subject' => 'O teu carrinho está à espera',
                    'preheader' => 'Guardámos os teus produtos para quando quiseres terminar.',
                    'headline' => 'Ficou algo a meio?',
                    'body' => "Olá,\n\nGuardámos o teu carrinho em {shop}. Podes retomá-lo com um clique.{if_first} {first_product} e os restantes produtos continuam disponíveis.{/if_first}\n\nSe tiveres alguma dúvida sobre produtos, envios ou devoluções, responde a este email.",
                    'cta' => 'Voltar ao carrinho',
                ],
                24 => [
                    'subject' => 'A tua seleção continua disponível',
                    'preheader' => 'Retoma quando quiseres em {shop}.',
                    'headline' => 'Ainda aqui, pronto para ti',
                    'body' => "Passaram 24 horas e o teu carrinho em {shop} continua guardado.\n\nDevoluções simples e apoio personalizado. Volta quando quiseres.",
                    'cta' => 'Retomar o meu pedido',
                ],
                48 => [
                    'subject' => 'Precisas de ajuda?',
                    'preheader' => 'Envios, tamanhos, devoluções — diz-nos e tratamos disso.',
                    'headline' => 'Tens alguma dúvida?',
                    'body' => "Para qualquer dúvida sobre envio, tamanho, compatibilidade ou devoluções, responde a este email — voltamos rapidamente.\n\nO teu carrinho em {shop} continua disponível.",
                    'cta' => 'Continuar a minha compra',
                ],
                72 => [
                    'subject' => 'Último aviso sobre o teu carrinho',
                    'preheader' => 'Último lembrete. Sem descontos nem ofertas, apenas informação clara.',
                    'headline' => 'Fechamos o lembrete',
                    'body' => "Este é o último email que enviaremos sobre este carrinho em {shop}.\n\nSem descontos, sem ofertas, sem portes grátis: queremos apenas respeitar o teu tempo e informar que a tua seleção continua disponível se decidires voltar.\n\nPodes cancelar a subscrição com um clique no final deste email.",
                    'cta' => 'Ver o meu carrinho',
                ],
            ],
            'ca' => [
                8 => [
                    'subject' => 'El teu carret t\'espera',
                    'preheader' => 'Hem desat els teus productes per quan vulguis acabar.',
                    'headline' => 'Et va quedar alguna cosa a mitges?',
                    'body' => "Hola,\n\nHem desat el teu carret a {shop}. Pots reprendre\'l amb un clic.{if_first} {first_product} i la resta de productes encara estan disponibles.{/if_first}\n\nQualsevol dubte sobre productes, enviament o devolucions, respon a aquest correu.",
                    'cta' => 'Tornar al carret',
                ],
                24 => [
                    'subject' => 'La teva selecció continua disponible',
                    'preheader' => 'Reprèn quan vulguis a {shop}.',
                    'headline' => 'Encara és aquí, llest per a tu',
                    'body' => "Han passat 24 hores i el teu carret a {shop} continua desat.\n\nDevolucions senzilles i atenció propera. Torna quan vulguis.",
                    'cta' => 'Reprendre la meva compra',
                ],
                48 => [
                    'subject' => 'Et podem ajudar?',
                    'preheader' => 'Enviaments, talles, devolucions — digues-nos i ho resolem.',
                    'headline' => 'Tens algun dubte?',
                    'body' => "Per qualsevol dubte sobre enviament, talla, compatibilitat o devolucions, respon a aquest correu — et contestem ràpid.\n\nEl teu carret a {shop} continua disponible.",
                    'cta' => 'Continuar la meva compra',
                ],
                72 => [
                    'subject' => 'Últim avís sobre el teu carret',
                    'preheader' => 'Últim recordatori. Sense descomptes ni regals, només informació clara.',
                    'headline' => 'Tanquem el recordatori',
                    'body' => "Aquest és l\'últim missatge que t\'enviarem sobre aquest carret a {shop}.\n\nSense descomptes, sense regals, sense enviament gratuït: només volem respectar el teu temps i avisar-te que la teva selecció continuarà allà si decideixes tornar.\n\nPots donar-te de baixa amb un clic al final del correu.",
                    'cta' => 'Veure el meu carret',
                ],
            ],
        ];

        return $data;
    }

    /** @return array<string,array<string,string>> */
    private static function winbackLibrary(): array
    {
        $data = [
            'es' => [
                'subject' => '¿Volvemos a vernos?',
                'preheader' => 'Hace unas semanas que no nos visitabas. Te dejamos algunas novedades.',
                'headline' => 'Ha pasado un tiempo',
                'body' => "Hola,\n\nHace unas semanas que no pasabas por {shop}. No queremos molestarte, solo recordarte que seguimos por aquí cuando lo necesites.\n\nSi ya no te interesa recibir estos correos, puedes darte de baja en un clic al pie de este mensaje.",
                'cta' => 'Ver novedades',
            ],
            'en' => [
                'subject' => 'Shall we catch up?',
                'preheader' => 'It has been a while since you last visited.',
                'headline' => 'It has been a while',
                'body' => "Hi,\n\nIt has been a few weeks since you visited {shop}. We won't pester you — just a friendly hello.\n\nIf you no longer want these emails, you can unsubscribe with one click below.",
                'cta' => 'See what is new',
            ],
            'fr' => [
                'subject' => 'On se revoit ?',
                'preheader' => 'Cela fait un moment que vous n\'êtes pas passé.',
                'headline' => 'Un petit bonjour',
                'body' => "Bonjour,\n\nCela fait quelques semaines que vous n'êtes pas passé sur {shop}. Sans vous déranger, juste un petit signe.\n\nSi vous ne souhaitez plus recevoir ces emails, vous pouvez vous désinscrire en un clic.",
                'cta' => 'Voir les nouveautés',
            ],
            'it' => [
                'subject' => 'Ci rivediamo?',
                'preheader' => 'È passato un po\' di tempo dall\'ultima visita.',
                'headline' => 'È passato un po\' di tempo',
                'body' => "Ciao,\n\nSono passate alcune settimane dalla tua ultima visita su {shop}. Solo un saluto, senza disturbare.\n\nSe non vuoi più ricevere queste email, puoi disiscriverti con un clic.",
                'cta' => 'Vedi le novità',
            ],
            'de' => [
                'subject' => 'Sehen wir uns wieder?',
                'preheader' => 'Es ist eine Weile her seit deinem letzten Besuch.',
                'headline' => 'Lange nicht gesehen',
                'body' => "Hallo,\n\nEs ist ein paar Wochen her, seit du bei {shop} warst. Nur ein kurzer Gruß.\n\nWenn du diese E-Mails nicht mehr erhalten möchtest, kannst du dich mit einem Klick abmelden.",
                'cta' => 'Neuigkeiten ansehen',
            ],
            'pt' => [
                'subject' => 'Voltamos a ver-nos?',
                'preheader' => 'Já passou algum tempo desde a tua última visita.',
                'headline' => 'Há quanto tempo',
                'body' => "Olá,\n\nJá passaram algumas semanas desde a tua última visita a {shop}. Só queríamos cumprimentar-te.\n\nSe já não quiseres receber estes emails, podes cancelar a subscrição com um clique.",
                'cta' => 'Ver novidades',
            ],
            'ca' => [
                'subject' => 'Ens tornem a veure?',
                'preheader' => 'Fa unes setmanes que no ens visites.',
                'headline' => 'Fa temps',
                'body' => "Hola,\n\nFa unes setmanes que no passes per {shop}. No volem molestar-te, només saludar.\n\nSi ja no t'interessen aquests correus, pots donar-te de baixa amb un clic.",
                'cta' => 'Veure novetats',
            ],
        ];

        return $data;
    }
}
