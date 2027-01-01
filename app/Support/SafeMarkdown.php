<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Markdown écrit par un agent (0.21.1), qui a pu lire une page web piégée : mise en forme et liens seulement. Ni image
 * (une adresse distante ferait sortir des données à l'ouverture), ni HTML, ni style.
 */
final class SafeMarkdown
{
    public static function html(?string $markdown): HtmlString
    {
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(500_000)
            ->allowElement('a', ['href', 'title'])->allowLinkSchemes(['https', 'http', 'mailto'])->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')->forceAttribute('a', 'target', '_blank')
            ->allowElement('ol', ['start'])->allowElement('th', ['align'])->allowElement('td', ['align']);
        foreach (['p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'em', 'del', 'code', 'pre', 'blockquote', 'ul', 'li', 'table', 'thead', 'tbody', 'tr'] as $element) {
            $config = $config->allowElement($element);
        }

        $html = Str::markdown((string) $markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return new HtmlString((new HtmlSanitizer($config))->sanitize($html));
    }
}
