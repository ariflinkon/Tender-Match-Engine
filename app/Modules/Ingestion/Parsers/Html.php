<?php

namespace App\Modules\Ingestion\Parsers;

use App\Modules\Ingestion\ParseFailed;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/** Small helpers for reading portal pages by their nodes. */
final class Html
{
    public static function xpath(string $html): DOMXPath
    {
        // Comments in these pages hold old copies of cells, so they go before parsing.
        $html = preg_replace(['~<!--.*?-->~s', '~<script\b.*?</script>~is'], '', $html) ?? '';
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();

        return new DOMXPath($document);
    }

    public static function text(?DOMNode $node, int $limit = 5000): string
    {
        $text = str_replace("\u{00a0}", ' ', $node?->textContent ?? '');

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, $limit);
    }

    /**
     * The pieces of a cell that line breaks separate. A comma inside a piece stays, so
     * "Ministry of Local Government, Rural Development and Co-operatives" is one piece.
     *
     * @return list<string>
     */
    public static function pieces(DOMElement $cell): array
    {
        $pieces = [''];
        $walk = function (DOMNode $node) use (&$walk, &$pieces): void {
            foreach ($node->childNodes as $child) {
                if ($child->nodeName === 'br') {
                    $pieces[] = '';
                } elseif ($child->nodeType === XML_TEXT_NODE) {
                    $pieces[array_key_last($pieces)] .= $child->textContent;
                } else {
                    $walk($child);
                }
            }
        };
        $walk($cell);
        $clean = array_map(fn (string $piece): string => trim(preg_replace('/\s+/u', ' ', str_replace("\u{00a0}", ' ', $piece)) ?? ''), $pieces);
        // The portal ends each piece but the last with a comma.
        $last = array_key_last($clean);
        foreach ($clean as $index => $piece) {
            $clean[$index] = $index === $last ? $piece : preg_replace('/,$/', '', $piece);
        }

        return array_values(array_filter($clean, fn (?string $piece): bool => $piece !== null && $piece !== ''));
    }

    /** The text of a cell with a semicolon where one paragraph, list item or row ends, so sentences do not run together. */
    public static function blocks(?DOMNode $node): string
    {
        $text = '';
        foreach ($node->childNodes ?? [] as $child) {
            $text .= $child->nodeType === XML_TEXT_NODE ? $child->textContent : ' '.self::blocks($child).(in_array($child->nodeName, ['p', 'li', 'tr', 'div'], true) ? '; ' : ' ');
        }

        return mb_substr(str_replace("\u{00a0}", ' ', $text), 0, 20000);
    }

    /** Portal times are Bangladesh Standard Time. They are stored in UTC. */
    public static function time(string $text): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{2}-[A-Z][a-z]{2}-\d{4})(?: (\d{2}:\d{2}))?$/', trim($text), $part)) {
            return null;
        }
        $time = CarbonImmutable::createFromFormat('!d-M-Y H:i', $part[1].' '.($part[2] ?? '00:00'), 'Asia/Dhaka');

        return $time?->format('d-M-Y') === $part[1] ? $time->utc() : null;
    }

    public static function date(string $text): ?string
    {
        return self::time($text)?->setTimezone('Asia/Dhaka')->toDateString();
    }

    public static function requireTime(string $text, string $field): CarbonImmutable
    {
        return self::time($text) ?? throw new ParseFailed("Unreadable date in $field");
    }

    /**
     * The portal writes "Amendment/Corrigendum issued : 1" where the status of an amended tender goes. That tender
     * still takes bids until it closes, so it is live with an amendment.
     *
     * @return array{status: string, amendment_no: int}
     */
    public static function status(string $text): array
    {
        if (preg_match('~^Amendment\s*/\s*Corrigendum issued\s*:?\s*(\d*)~i', $text, $part)) {
            return ['status' => 'Live', 'amendment_no' => max(1, (int) $part[1])];
        }

        return ['status' => mb_substr($text, 0, 30), 'amendment_no' => 0];
    }

    public static function method(string $label): ?string
    {
        if (preg_match('/\(([A-Z0-9 ]{2,12})\)\s*$/', $label, $part)) {
            return str_replace(' ', '', $part[1]);
        }

        return preg_match('/^[A-Z0-9]{2,12}$/', $label) ? $label : null;
    }
}
