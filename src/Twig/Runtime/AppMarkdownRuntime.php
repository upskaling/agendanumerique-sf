<?php

declare(strict_types=1);

namespace App\Twig\Runtime;

use Twig\Extension\RuntimeExtensionInterface;

class AppMarkdownRuntime implements RuntimeExtensionInterface
{
    /**
     * Convertit un fragment HTML en texte Markdown lisible par les agents IA.
     */
    public function htmlToMarkdown(?string $html): string
    {
        if (null === $html || '' === mb_trim($html)) {
            return '';
        }

        $text = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $text = preg_replace('#<li[^>]*>#i', '- ', $text) ?? $text;
        $text = preg_replace('#</(p|div|li|h[1-6]|tr|blockquote|pre)>#i', "\n\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return mb_trim($text);
    }
}
