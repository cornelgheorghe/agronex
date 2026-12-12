<?php

namespace App\Articles;

/**
 * The HTML of an article, made safe and plain: what the institutions publish (WordPress,
 * Elementor, Joomla) comes with scripts, styles, menus, photos and inline formatting.
 *
 * Kept: paragraphs, two heading levels (h2, h3), lists, quotes, tables, bold, italics and
 * links (http, https and mailto only, made absolute). Everything else is dropped (scripts,
 * forms, photos, whose rights we do not have) or unwrapped (div, span, font…), so no
 * attribute or style of the source page ever reaches ours.
 */
final class ArticleHtml
{
    private const DROP = ['script', 'style', 'noscript', 'iframe', 'img', 'picture', 'svg', 'video', 'audio', 'source', 'form',
        'input', 'button', 'select', 'textarea', 'figure', 'object', 'embed', 'nav', 'header', 'footer', 'aside', 'canvas', 'map', 'template', 'head', 'title', 'meta', 'link'];
    private const INLINE = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'sup' => 'sup', 'sub' => 'sub'];
    private const HEADINGS = ['h1' => 'h2', 'h2' => 'h2', 'h3' => 'h3', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3'];
    private const CONTAINERS = ['div', 'section', 'article', 'main', 'center', 'body', 'html', 'dl', 'dd', 'dt', 'details', 'summary', 'address', 'figcaption'];

    private string $base = '';

    public static function clean(string $html, string $baseUrl = ''): string
    {
        if (trim($html) === '') {
            return '';
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><html><body><div id="agronex-root">'.$html.'</div></body></html>', \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $dom->getElementById('agronex-root');
        if ($root === null) {
            return '';
        }
        $self = new self();
        $self->base = $baseUrl;

        return self::tidy($self->container($root));
    }

    /** Plain text, one line per block, for word counts, excerpts and key facts. */
    public static function text(string $html): string
    {
        $text = preg_replace('#</(p|h2|h3|li|tr|blockquote)>|<br>#', "\n", $html) ?? $html;
        $text = preg_replace('#</t[dh]>#', ' ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s*\n\s*/u', "\n", $text) ?? $text);
    }

    /**
     * The editors' own articles are typed in a plain box: an empty line starts a paragraph,
     * "## " a heading, "### " a smaller one, "- " a list item; **bold** and [text](https://…)
     * work inside a line.
     */
    public static function fromMarkup(string $markup): string
    {
        $html = '';
        $blocks = preg_split('/\n\s*\n/u', str_replace("\r", '', trim($markup))) ?: [];
        foreach ($blocks as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), static fn (string $l) => $l !== ''));
            if ($lines === []) {
                continue;
            }
            if (preg_match('/^(#{2,3})\s+(.+)$/u', $lines[0], $m) && \count($lines) === 1) {
                $tag = $m[1] === '##' ? 'h2' : 'h3';
                $html .= "<$tag>".self::inlineMarkup($m[2])."</$tag>";
                continue;
            }
            if (array_filter($lines, static fn (string $l) => !preg_match('/^[-*•]\s+/u', $l)) === []) {
                $html .= '<ul>'.implode('', array_map(static fn (string $l) => '<li>'.self::inlineMarkup((string) preg_replace('/^[-*•]\s+/u', '', $l)).'</li>', $lines)).'</ul>';
                continue;
            }
            $html .= '<p>'.implode('<br>', array_map(self::inlineMarkup(...), $lines)).'</p>';
        }

        return self::clean($html);
    }

    private static function inlineMarkup(string $line): string
    {
        $line = htmlspecialchars($line, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $line = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $line) ?? $line;

        return preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/u', '<a href="$2">$1</a>', $line) ?? $line;
    }

    /** Block content: runs of loose text and inline tags become paragraphs. */
    private function container(\DOMNode $parent): string
    {
        $out = '';
        $run = '';
        foreach ($parent->childNodes as $child) {
            [$html, $block] = $this->node($child);
            if ($block) {
                $out .= self::paragraph($run).$html;
                $run = '';
            } else {
                $run .= $html;
            }
        }

        return $out.self::paragraph($run);
    }

    /** @return array{0: string, 1: bool} the HTML and whether it is a block */
    private function node(\DOMNode $node): array
    {
        if ($node instanceof \DOMText) {
            return [self::escape($node->data), false];
        }
        if (!$node instanceof \DOMElement) {
            return ['', false];
        }
        $tag = strtolower($node->tagName);
        if (\in_array($tag, self::DROP, true)) {
            return ['', false];
        }
        if (isset(self::HEADINGS[$tag])) {
            $h = self::HEADINGS[$tag];
            $inner = trim($this->inline($node));

            return [$inner === '' ? '' : "<$h>$inner</$h>", true];
        }

        return match (true) {
            $tag === 'p' => [self::paragraph($this->inline($node)), true],
            $tag === 'ul', $tag === 'ol' => [$this->listOf($node, $tag), true],
            $tag === 'li' => ['<ul>'.$this->item($node).'</ul>', true],
            $tag === 'blockquote' => [($inner = $this->container($node)) === '' ? '' : "<blockquote>$inner</blockquote>", true],
            $tag === 'table' => [$this->table($node), true],
            $tag === 'hr' => ['', true],
            \in_array($tag, self::CONTAINERS, true) => $this->hasBlocks($node) ? [$this->container($node), true] : [self::paragraph($this->inline($node)), true],
            default => [$this->inlineElement($node), false],
        };
    }

    /** Inline content: block tags found inside are flattened to their text. */
    private function inline(\DOMNode $parent): string
    {
        $out = '';
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= self::escape($child->data);
            } elseif ($child instanceof \DOMElement) {
                $tag = strtolower($child->tagName);
                if (\in_array($tag, self::DROP, true)) {
                    continue;
                }
                $isBlock = isset(self::HEADINGS[$tag]) || \in_array($tag, ['p', 'ul', 'ol', 'li', 'table', 'tr', 'blockquote', ...self::CONTAINERS], true);
                $out .= $isBlock ? ' '.$this->inline($child).' ' : $this->inlineElement($child);
            }
        }

        return $out;
    }

    private function inlineElement(\DOMElement $el): string
    {
        $tag = strtolower($el->tagName);
        if ($tag === 'br') {
            return '<br>';
        }
        $inner = $this->inline($el);
        if (isset(self::INLINE[$tag])) {
            $t = self::INLINE[$tag];

            return trim($inner) === '' ? $inner : "<$t>$inner</$t>";
        }
        if ($tag === 'a') {
            $href = $this->href($el->getAttribute('href'));
            if ($href === null || trim(strip_tags($inner)) === '') {
                return $inner;
            }
            $external = str_starts_with($href, 'http');

            return '<a href="'.htmlspecialchars($href, \ENT_QUOTES | \ENT_HTML5, 'UTF-8').'"'.($external ? ' rel="noopener nofollow" target="_blank"' : '').'>'.$inner.'</a>';
        }

        return $inner;
    }

    private function listOf(\DOMElement $list, string $tag): string
    {
        $items = '';
        foreach ($list->childNodes as $child) {
            if ($child instanceof \DOMElement && strtolower($child->tagName) === 'li') {
                $items .= $this->item($child);
            } elseif ($child instanceof \DOMElement && \in_array(strtolower($child->tagName), ['ul', 'ol'], true)) {
                $items .= preg_replace('#^<[ou]l>|</[ou]l>$#', '', $this->listOf($child, strtolower($child->tagName))) ?? '';
            }
        }

        return $items === '' ? '' : "<$tag>$items</$tag>";
    }

    private function item(\DOMElement $li): string
    {
        $inner = trim($this->inline($li));

        return $inner === '' ? '' : "<li>$inner</li>";
    }

    private function table(\DOMElement $table): string
    {
        $rows = '';
        foreach ((new \DOMXPath($table->ownerDocument))->query('.//tr', $table) ?: [] as $tr) {
            $cells = '';
            foreach ($tr->childNodes as $cell) {
                if (!$cell instanceof \DOMElement || !\in_array($t = strtolower($cell->tagName), ['td', 'th'], true)) {
                    continue;
                }
                $span = '';
                foreach (['colspan', 'rowspan'] as $attr) {
                    $n = (int) $cell->getAttribute($attr);
                    $span .= $n > 1 && $n < 50 ? " $attr=\"$n\"" : '';
                }
                $cells .= "<$t$span>".trim($this->inline($cell))."</$t>";
            }
            $rows .= $cells === '' ? '' : "<tr>$cells</tr>";
        }

        return $rows === '' ? '' : "<table>$rows</table>";
    }

    private function hasBlocks(\DOMElement $el): bool
    {
        foreach ($el->getElementsByTagName('*') as $child) {
            $tag = strtolower($child->tagName);
            if (isset(self::HEADINGS[$tag]) || \in_array($tag, ['p', 'ul', 'ol', 'li', 'table', 'blockquote', 'div', 'section', 'article'], true)) {
                return true;
            }
        }

        return false;
    }

    private function href(string $href): ?string
    {
        $href = trim(html_entity_decode($href, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
        if ($href === '' || str_starts_with($href, '#')) {
            return null;
        }
        if (preg_match('#^mailto:[^\s@]+@[^\s@]+$#i', $href)) {
            return $href;
        }
        if (str_starts_with($href, '//')) {
            $href = 'https:'.$href;
        } elseif (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $href) && $this->base !== '') {
            $parts = parse_url($this->base);
            $origin = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
            $href = str_starts_with($href, '/') ? $origin.$href : rtrim(preg_replace('#/[^/]*$#', '/', $this->base) ?? $origin, '/').'/'.$href;
        }
        $scheme = strtolower((string) parse_url($href, \PHP_URL_SCHEME));

        return \in_array($scheme, ['http', 'https'], true) && parse_url($href, \PHP_URL_HOST) && \strlen($href) <= 700 ? $href : null;
    }

    private static function paragraph(string $inline): string
    {
        $inline = trim(preg_replace('#^(\s|<br>)+|(\s|<br>)+$#', '', $inline) ?? $inline);

        return trim(strip_tags($inline)) === '' ? '' : "<p>$inline</p>";
    }

    private static function escape(string $text): string
    {
        $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $text) ?? $text;
        $text = preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text;

        return htmlspecialchars($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }

    private static function tidy(string $html): string
    {
        $html = preg_replace('#<(p|li|h2|h3|td|th)([^>]*)>(\s|<br>)+#', '<$1$2>', $html) ?? $html;
        $html = preg_replace('#(\s|<br>)+</(p|li|h2|h3|td|th)>#', '</$2>', $html) ?? $html;
        $html = preg_replace('#(<br>\s*){3,}#', '<br><br>', $html) ?? $html;
        $html = preg_replace('#\s{2,}#', ' ', $html) ?? $html;
        // Lists typed as lines ("<br> * Grâu: 90 lei/ha") become real lists.
        $html = preg_replace_callback('#<p>(.*?)</p>#s', static function (array $m): string {
            $lines = array_map('trim', explode('<br>', $m[1]));
            $bullet = '/^(\*|-|•|·|–)\s+/u';
            if (\count(array_filter($lines, static fn (string $l) => (bool) preg_match($bullet, $l))) < 2) {
                return $m[0];
            }
            $out = '';
            $items = [];
            $text = [];
            foreach ($lines as $line) {
                if (preg_match($bullet, $line)) {
                    if ($text !== []) {
                        $out .= '<p>'.implode('<br>', $text).'</p>';
                        $text = [];
                    }
                    $items[] = '<li>'.preg_replace($bullet, '', $line).'</li>';
                } elseif ($line !== '') {
                    if ($items !== []) {
                        $out .= '<ul>'.implode('', $items).'</ul>';
                        $items = [];
                    }
                    $text[] = $line;
                }
            }

            return $out.($text !== [] ? '<p>'.implode('<br>', $text).'</p>' : '').($items !== [] ? '<ul>'.implode('', $items).'</ul>' : '');
        }, $html) ?? $html;
        do {
            $before = $html;
            $html = preg_replace('#<(strong|em|sup|sub)>\s*</\1>|<(p|li|h2|h3|ul|ol|blockquote)>\s*</\2>#', '', $html) ?? $html;
        } while ($html !== $before);

        return trim($html);
    }
}
