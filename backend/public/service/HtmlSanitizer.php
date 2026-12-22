<?php

/**
 * Cleans HTML of the editor of the admin (texts of the start page) with a whitelist, so the frontend can show it as it
 * is: only simple formatting, lists, headings and links (http, https, mailto) remain, every other attribute is removed.
 * Elements not on the list are replaced by their content, elements with code or embedded content (script, style,
 * iframe, ...) are removed with their content.
 */
class HtmlSanitizer
{
    /** allowed elements (lower case), without attributes except href of a */
    private const ALLOWED = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h3', 'h4', 'h5', 'blockquote', 'hr', 'a',
    ];

    /** removed with their content */
    private const DROPPED = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template', 'svg',
        'math', 'head', 'title', 'meta', 'link', 'base', 'textarea', 'select', 'option', 'button', 'input', 'form',
        'canvas', 'audio', 'video', 'source', 'track', 'img', 'picture',
    ];

    /** allowed targets of links */
    private const HREF_PATTERN = '#^(https?://|mailto:)#i';

    /** the cleaned HTML; '' if nothing but white space remains */
    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $source = new DOMDocument();
        // the meta element tells libxml the encoding (without it, it reads ISO-8859-1)
        $source->loadHTML(
            '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
            . '<body>' . $html . '</body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
        );
        $body = $source->getElementsByTagName('body')->item(0);
        if ($body === null) {
            return '';
        }

        $target = new DOMDocument('1.0', 'UTF-8');
        $root = $target->createElement('div');
        $target->appendChild($root);
        self::copyChildren($body, $root, $target);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $target->saveHTML($child);
        }
        // empty paragraphs at the start and the end (e.g. an Enter too much in the editor)
        $out = preg_replace('#^(\s*<p>(\s|<br>)*</p>)+|(<p>(\s|<br>)*</p>\s*)+$#', '', trim($out));
        // an empty editor gives <p></p>
        $empty = trim(strip_tags($out)) === '' && !str_contains($out, '<hr');
        return $empty ? '' : $out;
    }

    private static function copyChildren(DOMNode $from, DOMNode $to, DOMDocument $target): void
    {
        foreach ($from->childNodes as $node) {
            if ($node instanceof DOMText && !($node instanceof DOMCdataSection)) {
                $to->appendChild($target->createTextNode($node->nodeValue ?? ''));
            } elseif ($node instanceof DOMElement) {
                $name = strtolower($node->nodeName);
                if (in_array($name, self::DROPPED, true)) {
                    continue;
                }
                if (!in_array($name, self::ALLOWED, true)) {
                    // unknown element (div, span, font, ...): its content only
                    self::copyChildren($node, $to, $target);
                    continue;
                }
                $element = $target->createElement($name);
                if ($name === 'a') {
                    $href = trim($node->getAttribute('href'));
                    if (preg_match(self::HREF_PATTERN, $href) !== 1) {
                        // link with another target (javascript:, data:, relative): its text only
                        self::copyChildren($node, $to, $target);
                        continue;
                    }
                    $element->setAttribute('href', $href);
                    $element->setAttribute('target', '_blank');
                    $element->setAttribute('rel', 'noopener noreferrer');
                }
                $to->appendChild($element);
                self::copyChildren($node, $element, $target);
            }
            // comments, processing instructions, CDATA: removed
        }
    }
}
