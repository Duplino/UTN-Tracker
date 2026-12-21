<?php

declare(strict_types=1);

namespace App\Mail;

// Arma el HTML y el texto plano de un mail a partir de lo que se escribe en el panel
// de admin: asunto, mensaje en texto plano y un botón opcional. Las variables
// ({nombre}, etc.) ya vienen reemplazadas (ver MailVariables).
//
// El mensaje no es HTML: se escapa todo y se le da formato mínimo, para que un mail
// no pueda romper el diseño (ni meter nada raro) por un "<" mal puesto.
//   - Línea en blanco: párrafo nuevo. Salto de línea simple: <br>.
//   - **texto**: negrita.
//   - Links (http/https): clickeables.
//   - Líneas que empiezan con "- ": lista.
//   - Una línea con solo "---": separador.
//   - Una línea con solo ![descripción](https://...): imagen a todo el ancho.
final class EmailTemplate
{
    public const BRAND = 'UTN Tracker';
    private const COLOR = '#0d6efd';
    private const IMAGE = '~^!\[([^\]\n]*)\]\((https?://[^\s()]+)\)$~i';

    /**
     * @return array{html: string, text: string}
     */
    public static function render(
        string $subject,
        string $body,
        ?string $ctaLabel,
        ?string $ctaUrl,
        ?string $unsubscribeUrl,
    ): array {
        $hasCta = $ctaLabel !== null && $ctaLabel !== '' && self::isHttpUrl($ctaUrl);
        $blocks = self::blocks($body);

        $content = '';
        $text = [];
        foreach ($blocks as [$type, $value]) {
            if ($type === 'p') {
                $content .= '<p style="margin:0 0 16px;">' . self::inline(implode("\n", $value)) . '</p>';
                $text[] = preg_replace('/\*\*(.+?)\*\*/s', '$1', implode("\n", $value)) ?? '';
            } elseif ($type === 'ul') {
                $items = array_map(static fn (string $item): string => '<li style="margin:0 0 6px;">' . self::inline($item) . '</li>', $value);
                $content .= '<ul style="margin:0 0 16px;padding-left:22px;">' . implode('', $items) . '</ul>';
                $text[] = implode("\n", array_map(
                    static fn (string $item): string => '- ' . (preg_replace('/\*\*(.+?)\*\*/s', '$1', $item) ?? $item),
                    $value,
                ));
            } elseif ($type === 'hr') {
                $content .= '<hr style="border:0;border-top:1px solid #e9ecef;margin:24px 0;">';
                $text[] = '----------';
            } elseif ($type === 'img') {
                [$alt, $src] = $value;
                $content .= '<p style="margin:0 0 16px;"><img src="' . self::e($src) . '" alt="' . self::e($alt)
                    . '" width="504" style="display:block;width:100%;max-width:504px;height:auto;border:0;border-radius:6px;"></p>';
                if ($alt !== '') {
                    $text[] = "[{$alt}]";
                }
            }
        }

        $button = '';
        if ($hasCta) {
            $button = '<p style="margin:24px 0;"><a href="' . self::e((string) $ctaUrl) . '" style="display:inline-block;background:' . self::COLOR
                . ';color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;">' . self::e((string) $ctaLabel) . '</a></p>';
        }

        $footer = 'Recibís este mail porque tenés una cuenta en ' . self::BRAND . '.';
        if ($unsubscribeUrl !== null) {
            $footer .= ' <a href="' . self::e($unsubscribeUrl) . '" style="color:#6c757d;">Dejar de recibir estos mails</a>.';
        }

        $html = '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . self::e($subject) . '</title></head>'
            . '<body style="margin:0;padding:0;background:#f4f5f7;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f5f7;"><tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:8px;">'
            . '<tr><td style="padding:20px 28px;border-bottom:1px solid #e9ecef;font-family:Arial,Helvetica,sans-serif;font-size:18px;font-weight:700;color:' . self::COLOR . ';">' . self::BRAND . '</td></tr>'
            . '<tr><td style="padding:24px 28px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:#212529;">'
            . $content . $button
            . '</td></tr></table>'
            . '<p style="max-width:560px;margin:16px auto 0;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#6c757d;">' . $footer . '</p>'
            . '</td></tr></table></body></html>';

        $plain = trim(implode("\n\n", $text));
        if ($hasCta) {
            $plain .= "\n\n" . $ctaLabel . ': ' . $ctaUrl;
        }
        $plain .= "\n\n--\nRecibís este mail porque tenés una cuenta en " . self::BRAND . '.';
        if ($unsubscribeUrl !== null) {
            $plain .= "\nPara dejar de recibir estos mails: " . $unsubscribeUrl;
        }

        return ['html' => $html, 'text' => $plain];
    }

    /**
     * Parte el mensaje en bloques: párrafos (líneas seguidas), listas (líneas "- "),
     * separadores ("---") e imágenes. Una lista o una imagen no necesitan línea en
     * blanco antes o después.
     *
     * @return list<array{0: string, 1: mixed}>
     */
    public static function blocks(string $body): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", trim($body)));
        $blocks = [];
        $current = null; // ['p'|'ul', list<string>]
        $flush = static function () use (&$blocks, &$current): void {
            if ($current !== null && $current[1] !== []) {
                $blocks[] = $current;
            }
            $current = null;
        };
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                $flush();
            } elseif (preg_match('/^-{3,}$/', $trimmed)) {
                $flush();
                $blocks[] = ['hr', null];
            } elseif (preg_match(self::IMAGE, $trimmed, $m)) {
                $flush();
                $blocks[] = ['img', [trim($m[1]), $m[2]]];
            } elseif (preg_match('/^[-•]\s+(.+)$/u', $trimmed, $m)) {
                if ($current === null || $current[0] !== 'ul') {
                    $flush();
                    $current = ['ul', []];
                }
                $current[1][] = $m[1];
            } else {
                if ($current === null || $current[0] !== 'p') {
                    $flush();
                    $current = ['p', []];
                }
                $current[1][] = $line;
            }
        }
        $flush();
        return $blocks;
    }

    public static function isHttpUrl(?string $url): bool
    {
        if ($url === null || $url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return $scheme === 'https' || $scheme === 'http';
    }

    private static function inline(string $text): string
    {
        $html = self::e($text);
        // Links primero, sobre el texto ya escapado (los & quedan como &amp;, que en un href está bien).
        $html = preg_replace_callback(
            '~\bhttps?://[^\s<]+[^\s<.,;:!?)\]\'"]~i',
            static fn (array $m): string => '<a href="' . $m[0] . '" style="color:' . self::COLOR . ';">' . $m[0] . '</a>',
            $html,
        ) ?? $html;
        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html) ?? $html;
        return nl2br($html, false);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
