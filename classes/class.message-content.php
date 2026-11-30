<?php

declare (strict_types=1);
/** The editor's restricted HTML vocabulary, sanitized on input and output. */
final class MessageContent
{
    public function __construct(&$database = null)
    {
    }
    public function clean(string $html): string
    {
        if (strlen($html) > 65535) {
            throw new DomainException('The formatted message is too long (maximum 65 KB).');
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML('<?xml encoding="UTF-8"><!doctype html><html><body>' . $this->normalizeEntities($html) . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if (!$loaded) {
                throw new DomainException('The formatted message could not be read.');
            }
            $body = $document->getElementsByTagName('body')->item(0);
            if (!$body) {
                return '';
            }
            $this->cleanChildren($body);
            $result = '';
            foreach ($body->childNodes as $child) {
                $result .= $document->saveHTML($child);
            }
            return $result;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
    private function cleanChildren(DOMNode $parent): void
    {
        $allowed = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup', 'h1', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'span', 'a'];
        $discard = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'noembed', 'noframes', 'xmp', 'plaintext', 'textarea', 'title', 'head', 'link', 'meta', 'base'];
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMCdataSection) {
                $parent->replaceChild($parent->ownerDocument->createTextNode($child->data), $child);
                continue;
            }
            if ($child instanceof DOMText) {
                continue;
            }
            if (!$child instanceof DOMElement) {
                $parent->removeChild($child);
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, $discard, true) || str_contains($tag, ':')) {
                $parent->removeChild($child);
                continue;
            }
            $this->cleanChildren($child);
            if (!in_array($tag, $allowed, true)) {
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }
            $href = $child->getAttribute('href');
            $title = $child->getAttribute('title');
            $style = $child->getAttribute('style');
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttributeNode($attribute);
            }
            if ($tag === 'a') {
                if ($this->safeUrl($href)) {
                    $child->setAttribute('href', trim($href));
                }
                if ($title !== '') {
                    $child->setAttribute('title', $title);
                }
                $child->setAttribute('rel', 'nofollow');
            }
            if (in_array($tag, ['p', 'li', 'span'], true)) {
                $cleanStyle = $this->cleanStyle($style);
                if ($cleanStyle !== '') {
                    $child->setAttribute('style', $cleanStyle);
                }
            }
        }
    }
    private function safeUrl(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return false;
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);
        return $scheme === null || is_string($scheme) && in_array(strtolower($scheme), ['http', 'https', 'mailto'], true);
    }
    private function cleanStyle(string $style): string
    {
        $result = [];
        foreach (explode(';', $style) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $property = strtolower(trim($parts[0]));
            $value = strtolower(trim($parts[1]));
            if ($property === 'text-align' && in_array($value, ['left', 'right', 'center', 'justify'], true)) {
                $result[$property] = $value;
            }
            if ($property === 'padding-left' && preg_match('/^(?:0|(?:\d{1,4}(?:\.\d{1,6})?)(?:px|pt|em|ex|rem|in|cm|mm|pc|%))$/D', $value)) {
                $result[$property] = $value;
            }
            if (in_array($property, ['color', 'background-color'], true) && $this->safeColor($value)) {
                $result[$property] = $value;
            }
        }
        return implode('; ', array_map(fn($key) => $key . ': ' . $result[$key], array_keys($result)));
    }
    private function safeColor(string $value): bool
    {
        if (preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/D', $value)) {
            return true;
        }
        // A single alphabetic color keyword cannot introduce CSS functions,
        // escapes, URLs or additional declarations. Browsers ignore unknown names.
        if (preg_match('/^[a-z]{1,32}$/D', $value)) {
            return true;
        }
        if (!preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/D', $value, $matches)) {
            return false;
        }
        return (int) $matches[1] <= 255 && (int) $matches[2] <= 255 && (int) $matches[3] <= 255;
    }
    public function normalizeEntities(string $html): string
    {
        $html = preg_replace('/&(?:amp;)+(comma|colon);/', '&$1;', $html) ?? $html;
        return preg_replace_callback('/&[A-Za-z][A-Za-z0-9]+;/', function (array $match): string {
            $decoded = html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $match[0]) {
                return $match[0];
            }
            return implode('', array_map(fn(string $char): string => '&#' . mb_ord($char, 'UTF-8') . ';', mb_str_split($decoded, 1, 'UTF-8')));
        }, $html) ?? $html;
    }
    public function text(string $html): string
    {
        $html = $this->normalizeEntities($html);
        $text = preg_replace('~</(?:p|h[1-3]|li|blockquote|pre)>|<br\s*/?>~i', "\n", $html);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(str_replace(" ", ' ', $text));
    }
}
