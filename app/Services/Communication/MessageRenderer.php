<?php

namespace App\Services\Communication;

use App\Models\User;
use App\Support\Markdown;
use DOMDocument;
use DOMElement;
use DOMText;
use DOMXPath;
use Illuminate\Support\Collection;

/**
 * Turns message Markdown into safe HTML (Support\Markdown: raw HTML escaped, unsafe links dropped,
 * images shown as links so nothing remote is loaded), then:
 * - wraps @username mentions of people who may read the conversation (outside code and links);
 * - tags links to GitHub issues and pull requests so they render as references.
 *
 * External pages are never fetched (no server-side link preview: no SSRF, no tracking).
 */
class MessageRenderer
{
    public const MENTION_PATTERN = '/(?<![\w@.])@([a-z0-9][a-z0-9.]{0,39})/i';

    private const GITHUB_PATTERN = '#^https://github\.com/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)/(issues|pull)/(\d+)(?:[/?\#].*)?$#';

    /**
     * @param  Collection<int, User>  $mentionable  people who may be mentioned (they can read the conversation)
     * @return array{html: string, mentions: list<int>, references: list<array{type: string, repository: string, number: int, url: string}>}
     */
    public function render(string $body, Collection $mentionable): array
    {
        $html = Markdown::toHtml($body);
        $byUsername = $mentionable->filter(fn (User $u) => $u->username)->keyBy(fn (User $u) => mb_strtolower($u->username));
        $mentions = [];
        $references = [];

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="m">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($document);

        foreach (iterator_to_array($xpath->query('//text()[not(ancestor::code) and not(ancestor::pre) and not(ancestor::a)]')) as $text) {
            /** @var DOMText $text */
            if (! preg_match(self::MENTION_PATTERN, $text->data)) {
                continue;
            }

            $fragment = $document->createDocumentFragment();
            $parts = preg_split(self::MENTION_PATTERN, $text->data, -1, PREG_SPLIT_DELIM_CAPTURE);

            foreach ($parts as $i => $part) {
                if ($i % 2 === 0) {
                    $fragment->appendChild($document->createTextNode($part));

                    continue;
                }

                $user = $byUsername->get(mb_strtolower(rtrim($part, '.')));
                if ($user === null) {
                    $fragment->appendChild($document->createTextNode('@'.$part));

                    continue;
                }

                $span = $document->createElement('span');
                $span->setAttribute('class', 'msg-mention');
                $span->setAttribute('data-user', (string) $user->id);
                $span->appendChild($document->createTextNode('@'.$user->username));
                $fragment->appendChild($span);
                if (str_ends_with($part, '.')) {
                    $fragment->appendChild($document->createTextNode('.'));
                }
                $mentions[] = $user->id;
            }

            $text->parentNode->replaceChild($fragment, $text);
        }

        foreach ($xpath->query('//a[@href]') as $link) {
            /** @var DOMElement $link */
            if (preg_match(self::GITHUB_PATTERN, $link->getAttribute('href'), $m)) {
                $type = $m[2] === 'pull' ? 'github_pull' : 'github_issue';
                $link->setAttribute('class', 'msg-ref msg-ref-'.$type);
                $references[$m[1].'#'.$m[3].$type] = ['type' => $type, 'repository' => $m[1], 'number' => (int) $m[3], 'url' => $link->getAttribute('href')];
            }
        }

        $root = $document->getElementById('m');
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $document->saveHTML($child);
        }

        return ['html' => $out, 'mentions' => array_values(array_unique($mentions)), 'references' => array_values($references)];
    }
}
