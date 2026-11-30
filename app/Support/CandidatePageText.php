<?php

namespace App\Support;

// Turns the plain text typed in the CMS for a candidate into the tabs and blocks of the candidate's screen page.
//
//   ## Tab name | Big title | Small line above     a new tab (title and small line are optional)
//   - a point                                      a bullet
//   2009 - 2018 | what they did                    a timeline row
//   ### Box title                                  a box; the lines under it (until an empty line) are its text
//   ### 1. Box title                               a numbered box
//   image: slide1.png                              a picture that fills the page (a file put on the server for this
//                                                  poll and member; the page then shows only the picture)
//   anything else                                  a paragraph
class CandidatePageText
{
    // the only picture names accepted: a plain file name, no folders, png or jpg
    public const IMAGE_NAME = '[A-Za-z0-9][A-Za-z0-9_-]*\.(?:png|jpg|jpeg)';

    public static function parse(?string $text): array
    {
        $pages = [];
        $page = null;
        $card = null;

        $newPage = function (string $tab, string $title = '', string $over = '') {
            return ['tab' => $tab, 'title' => $title !== '' ? $title : $tab, 'over' => $over,
                'lead' => [], 'para' => [], 'timeline' => [], 'cards' => [], 'numbered' => false, 'image' => ''];
        };
        $closeCard = function () use (&$card, &$page) {
            if ($card !== null) {
                $page['cards'][] = $card;
                $card = null;
            }
        };

        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $raw) {
            $line = trim($raw);

            if (preg_match('/^##(?!#)\s*(.+)$/u', $line, $m)) {
                $closeCard();
                if ($page !== null) {
                    $pages[] = $page;
                }
                $parts = array_map('trim', explode('|', $m[1]));
                $page = $newPage($parts[0], $parts[1] ?? '', $parts[2] ?? '');
                continue;
            }
            if ($line === '') {
                if ($card !== null && $card[1] !== '') {
                    $closeCard();
                }
                continue;
            }
            if ($page === null) {
                $page = $newPage('المشروع');
            }
            if (preg_match('/^image:\s*(' . self::IMAGE_NAME . ')$/i', $line, $m)) {
                $closeCard();
                $page['image'] = $m[1];
                continue;
            }
            if (preg_match('/^###\s*(.+)$/u', $line, $m)) {
                $closeCard();
                $title = $m[1];
                if (preg_match('/^[0-9٠-٩]+\s*[.\-)]\s*(.+)$/u', $title, $n)) {
                    $title = $n[1];
                    $page['numbered'] = true;
                }
                $card = [$title, ''];
                continue;
            }
            if ($card !== null) {
                $card[1] .= ($card[1] === '' ? '' : ' ') . $line;
                continue;
            }
            if (preg_match('/^([0-9٠-٩]{4}(?:\s*[-–]\s*[0-9٠-٩]{4})?)\s*\|\s*(.+)$/u', $line, $m)) {
                $page['timeline'][] = [$m[1], $m[2]];
            } elseif (preg_match('/^[-•*]\s+(.+)$/u', $line, $m)) {
                $page['lead'][] = $m[1];
            } else {
                $page['para'][] = $line;
            }
        }
        $closeCard();
        if ($page !== null) {
            $pages[] = $page;
        }

        return $pages;
    }
}
