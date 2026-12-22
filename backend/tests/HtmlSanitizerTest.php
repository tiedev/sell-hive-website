<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public static function cleaned(): array
    {
        return [
            'formatting stays' => [
                '<p>Ein <strong>fetter</strong>, <em>kursiver</em>, <u>unterstrichener</u> und <s>gestrichener</s> Text<br>mit Umbruch.</p>',
                '<p>Ein <strong>fetter</strong>, <em>kursiver</em>, <u>unterstrichener</u> und <s>gestrichener</s> Text<br>mit Umbruch.</p>',
            ],
            'lists and headings stay' => [
                '<h3>Ablauf</h3><ol><li><p>eins</p></li><li><p>zwei</p></li></ol><ul><li>drei</li></ul><blockquote><p>Zitat</p></blockquote><hr>',
                '<h3>Ablauf</h3><ol><li><p>eins</p></li><li><p>zwei</p></li></ol><ul><li>drei</li></ul><blockquote><p>Zitat</p></blockquote><hr>',
            ],
            'umlauts and entities' => ['<p>Größe &amp; Ä &lt;b&gt;</p>', '<p>Größe &amp; Ä &lt;b&gt;</p>'],
            'script removed with its content' => ['<p>Hallo<script>alert(1)</script></p>', '<p>Hallo</p>'],
            'style and iframe removed' => ['<style>p{}</style><iframe src="https://x"></iframe><p>a</p>', '<p>a</p>'],
            'event handler removed' => ['<p onclick="alert(1)" class="x" style="color:red">a</p>', '<p>a</p>'],
            'image removed' => ['<p>a<img src="x" onerror="alert(1)"></p>', '<p>a</p>'],
            'unknown element unwrapped' => ['<div><span style="color:red">a</span></div><font>b</font>', 'ab'],
            'link gets target and rel' => [
                '<a href="https://example.org/a?b=1&amp;c=2" onclick="x()" rel="nofollow">hier</a>',
                '<a href="https://example.org/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">hier</a>',
            ],
            'mailto link stays' => ['<a href="mailto:info@example.org">Mail</a>', '<a href="mailto:info@example.org" target="_blank" rel="noopener noreferrer">Mail</a>'],
            'javascript link: text only' => ['<a href="javascript:alert(1)">klick</a>', 'klick'],
            'javascript link with spaces: text only' => ['<a href=" JaVaScRiPt:alert(1)">klick</a>', 'klick'],
            'data link: text only' => ['<a href="data:text/html,x">klick</a>', 'klick'],
            'relative link: text only' => ['<a href="/backend/settings">klick</a>', 'klick'],
            'comment removed' => ['<p>a<!-- <script>x</script> --></p>', '<p>a</p>'],
            'broken HTML is closed' => ['<p><strong>a', '<p><strong>a</strong></p>'],
            'escaped script stays text' => ['&lt;script&gt;alert(1)&lt;/script&gt;', '&lt;script&gt;alert(1)&lt;/script&gt;'],
            'empty paragraphs at start and end removed' => ['<p></p><p><br></p><p>a</p><p></p><p>b</p><p><br></p><p></p>', '<p>a</p><p></p><p>b</p>'],
            'empty editor' => ['<p></p>', ''],
            'only white space' => ['  ', ''],
            'only a script' => ['<script>alert(1)</script>', ''],
        ];
    }

    #[DataProvider('cleaned')]
    public function testSanitize(string $html, string $expected): void
    {
        $this->assertSame($expected, HtmlSanitizer::sanitize($html));
    }

    public function testCleanHtmlStaysTheSame(): void
    {
        $html = '<p>Text mit <strong>fett</strong> und <a href="https://example.org" target="_blank" rel="noopener noreferrer">Link</a></p>';
        $this->assertSame($html, HtmlSanitizer::sanitize(HtmlSanitizer::sanitize($html)));
    }
}
