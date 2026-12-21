<?php

declare(strict_types=1);

namespace Banqiao\System;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * 文章富文本白名单过滤器。
 *
 * 写入前在服务端重新解析 DOM，丢弃脚本、事件属性、危险 URL 与外链图片；
 * 输出时仍会经过 e() 或原样输出已清洗 HTML，绝不信任编辑器的客户端过滤。
 */
final class HtmlSanitizer
{
    /** @var array<string, list<string>> */
    private const ALLOWED = [
        'p' => ['style', 'class'],
        'div' => ['style', 'class'],
        'br' => [],
        'hr' => [],
        'h1' => ['style', 'class'],
        'h2' => ['style', 'class'],
        'h3' => ['style', 'class'],
        'h4' => ['style', 'class'],
        'h5' => ['style', 'class'],
        'h6' => ['style', 'class'],
        'strong' => [],
        'b' => [],
        'em' => [],
        'i' => [],
        'u' => [],
        's' => [],
        'del' => [],
        'ins' => [],
        'sub' => [],
        'sup' => [],
        'blockquote' => ['style', 'class'],
        'ul' => ['class'],
        'ol' => ['start', 'class'],
        'li' => ['style', 'class', 'data-list'],
        'a' => ['href', 'title'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'figure' => [],
        'figcaption' => [],
        'pre' => ['class'],
        'code' => ['class'],
        'table' => ['style', 'class'],
        'caption' => ['class'],
        'thead' => ['class'],
        'tbody' => ['class'],
        'tfoot' => ['class'],
        'tr' => ['class'],
        'th' => ['colspan', 'rowspan', 'style', 'class'],
        'td' => ['colspan', 'rowspan', 'style', 'class'],
        'colgroup' => [],
        'col' => ['width', 'style'],
        'span' => ['style', 'class'],
    ];

    /** @var list<string> */
    private const STYLE_PROPERTIES = [
        'text-align',
        'color',
        'background-color',
        'font-family',
        'font-size',
        'line-height',
        'text-indent',
        'direction',
    ];

    /** @var list<string> */
    private const TABLE_DATA_ATTRIBUTES = [
        'data-table-id',
        'data-row-id',
        'data-col-id',
        'data-wrap-tag',
        'data-rowspan',
        'data-colspan',
        'data-tag',
        'data-empty-row',
        'data-full',
        'data-align',
        'data-freeze-row',
        'data-freeze-col',
    ];

    /** @var list<string> */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'form', 'input', 'button', 'textarea', 'select', 'option', 'optgroup', 'link',
        'meta', 'base', 'svg', 'math', 'video', 'audio', 'source', 'track', 'canvas',
        'template', 'noscript', 'dialog', 'portal', 'marquee',
    ];

    public static function clean(string $html): string
    {
        $html = str_replace("\0", '', $html);
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            . '</head><body><div id="xb-sanitize-root">' . $html . '</div></body></html>';
        $loaded = $document->loadHTML(
            $wrapped,
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return '';
        }

        $root = null;
        foreach ($document->getElementsByTagName('div') as $candidate) {
            if ($candidate->getAttribute('id') === 'xb-sanitize-root') {
                $root = $candidate;
                break;
            }
        }
        if (!$root instanceof DOMElement) {
            return '';
        }

        self::cleanChildren($root);
        $output = '';
        foreach ($root->childNodes as $child) {
            $rendered = $document->saveHTML($child);
            if ($rendered !== false) {
                $output .= $rendered;
            }
        }

        return trim($output);
    }

    private static function cleanChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node instanceof DOMComment) {
                $parent->removeChild($node);
                continue;
            }
            if (!$node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->nodeName);
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $parent->removeChild($node);
                continue;
            }

            if (!array_key_exists($tag, self::ALLOWED)) {
                self::cleanChildren($node);
                while ($node->firstChild !== null) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            self::cleanChildren($node);
            self::filterAttributes($node, $tag);

            if ($tag === 'a' && !$node->hasAttribute('href')) {
                while ($node->firstChild !== null) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
            } elseif ($tag === 'img' && !$node->hasAttribute('src')) {
                $parent->removeChild($node);
            }
        }
    }

    private static function filterAttributes(DOMElement $element, string $tag): void
    {
        $allowed = self::ALLOWED[$tag];
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $attributes[] = $attribute->nodeName;
        }

        foreach ($attributes as $name) {
            $lower = strtolower($name);
            $isTableData = self::isTableDataAttribute($tag, $lower);
            if (!in_array($lower, $allowed, true) && !$isTableData) {
                $element->removeAttribute($name);
                continue;
            }

            $value = $element->getAttribute($name);
            if ($lower === 'href') {
                $safe = self::safeHref($value);
                if ($safe === null) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute('href', $safe);
                }
            } elseif ($lower === 'src') {
                $safe = self::safeImageSrc($value);
                if ($safe === null) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute('src', $safe);
                }
            } elseif ($lower === 'style') {
                $style = self::safeStyle($value);
                if ($style === '') {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute('style', $style);
                }
            } elseif ($lower === 'width' && $tag === 'col') {
                if (preg_match('/^[1-9][0-9]{0,3}(?:px|%)?$/', trim($value)) !== 1) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute($name, trim($value));
                }
            } elseif (in_array($lower, ['width', 'height'], true)) {
                if (preg_match('/^[1-9][0-9]{0,3}$/', trim($value)) !== 1 || (int) $value > 5000) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute($name, (string) (int) $value);
                }
            } elseif (in_array($lower, ['colspan', 'rowspan'], true)) {
                if (preg_match('/^[1-9][0-9]?$/', trim($value)) !== 1 || (int) $value > 20) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute($name, (string) (int) $value);
                }
            } elseif ($lower === 'start') {
                if (preg_match('/^[1-9][0-9]{0,4}$/', trim($value)) !== 1) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute($name, (string) (int) $value);
                }
            } elseif ($lower === 'class') {
                $classes = [];
                foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
                    if (preg_match('/^(?:ql-[a-z0-9-]{1,60}|language-[a-z0-9+#_-]{1,30})$/i', $token) === 1) {
                        $classes[] = $token;
                    }
                }
                if ($classes === []) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute('class', implode(' ', array_unique($classes)));
                }
            } elseif ($lower === 'data-list') {
                $listType = strtolower(trim($value));
                if ($tag !== 'li' || !in_array($listType, ['ordered', 'bullet', 'checked', 'unchecked'], true)) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute('data-list', $listType);
                }
            } elseif ($isTableData) {
                $safeValue = self::safeTableData($lower, $value);
                if ($safeValue === null) {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute($lower, $safeValue);
                }
            } elseif (in_array($lower, ['title', 'alt'], true)) {
                $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
                if ($clean === '') {
                    $element->removeAttribute($name);
                } else {
                    $element->setAttribute($name, mb_substr($clean, 0, 200));
                }
            }
        }

        if ($tag === 'a' && $element->hasAttribute('href')) {
            $href = $element->getAttribute('href');
            if (preg_match('~^https?://~i', $href) === 1) {
                $element->setAttribute('target', '_blank');
                $element->setAttribute('rel', 'noopener noreferrer nofollow ugc');
            } elseif (preg_match('~^mailto:~i', $href) === 1) {
                $element->setAttribute('rel', 'nofollow ugc');
            }
        }

        if ($tag === 'img' && $element->hasAttribute('src')) {
            $element->setAttribute('loading', 'lazy');
            $element->setAttribute('decoding', 'async');
        }
    }

    private static function safeHref(string $value): ?string
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $value = (string) preg_replace('/[\x00-\x20\x7F]+/', '', $value);
        if ($value === '' || strlen($value) > 2048) {
            return null;
        }
        if ($value[0] === '#') {
            return $value;
        }
        if ($value[0] === '/' && !str_starts_with($value, '//') && !str_starts_with($value, '/\\')) {
            return $value;
        }
        if (preg_match('~^https?://~i', $value) === 1) {
            $parts = parse_url($value);

            return is_array($parts) && !empty($parts['host']) ? $value : null;
        }
        if (preg_match('~^mailto:[^\s]+@[^\s]+$~i', $value) === 1) {
            return $value;
        }

        return null;
    }

    private static function isTableDataAttribute(string $tag, string $name): bool
    {
        if (!in_array($tag, ['div', 'table', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'], true)) {
            return false;
        }

        return in_array($name, self::TABLE_DATA_ATTRIBUTES, true);
    }

    private static function safeTableData(string $attribute, string $value): ?string
    {
        if (strlen($value) > 1000) {
            return null;
        }
        if (in_array($attribute, ['data-table-id', 'data-row-id', 'data-col-id'], true)) {
            return preg_match('/^[A-Za-z0-9_-]{1,80}$/', $value) === 1 ? $value : null;
        }
        if ($attribute === 'data-wrap-tag') {
            return in_array($value, ['tbody', 'thead', 'tfoot'], true) ? $value : null;
        }
        if (in_array($attribute, ['data-rowspan', 'data-colspan', 'data-freeze-row', 'data-freeze-col'], true)) {
            return preg_match('/^[0-9]{1,3}$/', $value) === 1 ? $value : null;
        }
        if ($attribute === 'data-tag') {
            return in_array($value, ['td', 'th'], true) ? $value : null;
        }
        if ($attribute === 'data-full') {
            return in_array($value, ['true', 'false'], true) ? $value : null;
        }
        if ($attribute === 'data-align') {
            return in_array($value, ['left', 'center', 'right'], true) ? $value : null;
        }
        if ($attribute === 'data-empty-row') {
            $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));

            return mb_substr($clean, 0, 1000);
        }

        return null;
    }

    private static function safeImageSrc(string $value): ?string
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $prefix = (BANQIAO_BASE === '' ? '' : BANQIAO_BASE) . '/content/uploads/';
        $pattern = '~^' . preg_quote($prefix, '~')
            . '\d{4}/(?:0[1-9]|1[0-2])/[a-f0-9]{32}\.(?:jpg|png|webp)$~D';

        return preg_match($pattern, $value) === 1 ? $value : null;
    }

    private static function safeStyle(string $value): string
    {
        $value = (string) preg_replace('~/\*.*?\*/~s', '', $value);
        if ($value === '' || preg_match('/[\\\\<>{}@]/', $value) === 1) {
            return '';
        }

        $declarations = [];
        foreach (explode(';', $value) as $declaration) {
            if (trim($declaration) === '' || !str_contains($declaration, ':')) {
                continue;
            }
            [$property, $propertyValue] = explode(':', $declaration, 2);
            $property = strtolower(trim($property));
            $propertyValue = trim($propertyValue);
            if (!in_array($property, self::STYLE_PROPERTIES, true)) {
                continue;
            }
            $safeValue = self::safeStyleValue($property, $propertyValue);
            if ($safeValue === null) {
                continue;
            }
            $declarations[] = $property . ':' . $safeValue;
        }

        return implode(';', array_unique($declarations));
    }

    private static function safeStyleValue(string $property, string $value): ?string
    {
        if ($value === '' || preg_match('/url\s*\(|expression\s*\(|javascript\s*:/i', $value) === 1) {
            return null;
        }

        if ($property === 'text-align') {
            return preg_match('/^(left|right|center|justify)$/i', $value) === 1 ? strtolower($value) : null;
        }
        if ($property === 'direction') {
            return preg_match('/^(ltr|rtl)$/i', $value) === 1 ? strtolower($value) : null;
        }
        if ($property === 'color' || $property === 'background-color') {
            if ($property === 'background-color' && strtolower($value) === 'transparent') {
                return 'transparent';
            }
            if (preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) === 1) {
                return strtolower($value);
            }
            if (preg_match('/^rgba?\([0-9.,%\s]+\)$/i', $value) === 1) {
                return (string) preg_replace('/\s+/', ' ', $value);
            }

            return null;
        }
        if ($property === 'font-family') {
            if (strlen($value) > 120 || preg_match('/^[\p{L}\p{N}\s,"\'\-_,]+$/u', $value) !== 1) {
                return null;
            }

            return $value;
        }
        if ($property === 'font-size') {
            return preg_match('/^(?:0|[0-9]{1,3}(?:\.[0-9]+)?)(?:px|em|rem|%|pt)$/i', $value) === 1 ? $value : null;
        }
        if ($property === 'line-height') {
            $pattern = '/^(?:[0-9]{1,2}(?:\.[0-9]+)?|[0-9]{1,3}(?:\.[0-9]+)?(?:px|em|rem|%|pt))$/i';

            return preg_match($pattern, $value) === 1
                ? $value
                : null;
        }
        if ($property === 'text-indent') {
            return preg_match('/^-?(?:[0-9]{1,3}(?:\.[0-9]+)?)(?:px|em|rem|%)?$/i', $value) === 1 ? $value : null;
        }

        return null;
    }

    /**
     * 转为纯文本以判断正文是否为空。
     */
    public static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
