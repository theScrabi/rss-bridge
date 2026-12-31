<?php

class LWNprevBridge extends BridgeAbstract
{
    const MAINTAINER = 'Pierre Mazière';
    const NAME = 'LWN Free Weekly Edition';
    const URI = 'https://lwn.net/';
    const CACHE_TIMEOUT = 604800; // 1 week
    const DESCRIPTION = 'LWN Free Weekly Edition available one week late';

    private const HEADER_CLASSES = ['Cat1HL', 'Cat2HL', 'Cat3HL', 'SummaryHL'];

    private $editionTimeStamp;

    public function getURI()
    {
        return self::URI . 'free/bigpage';
    }

    public function collectData(): void
    {
        // Because the LWN page is written in loose HTML and not XHTML,
        // Simple HTML Dom is not accurate enough for the job
        $content = getContents($this->getURI());

        libxml_use_internal_errors(true);
        $html = new DOMDocument();
        $html->loadHTML($content);
        libxml_clear_errors();

        $xpath = new DOMXPath($html);

        $edition = $xpath->query('//h1[not(@class)]');
        if ($edition->length !== 0) {
            $text = $edition->item(0)->textContent;
            $pos = strpos($text, 'for ');
            if ($pos !== false) {
                $this->editionTimeStamp = strtotime(substr($text, $pos + strlen('for ')));
            }
        }

        $conditions = array_map(function ($class) {
            return '@class="' . $class . '"';
        }, self::HEADER_CLASSES);
        $headers = $xpath->query('//*[' . implode(' or ', $conditions) . ']');

        // Category headers seen so far: [Cat1HL, Cat2HL]
        $cats = ['', ''];
        foreach ($headers as $header) {
            $text = trim($header->textContent);
            switch ($header->getAttribute('class')) {
                case 'Cat1HL':
                    $cats = [$text, ''];
                    break;
                case 'Cat2HL':
                    $cats[1] = $text;
                    break;
                case 'Cat3HL':
                    $this->items[] = $this->getCat3Item($header, $cats);
                    break;
                case 'SummaryHL':
                    if ($cats[0] === '') {
                        $item = $this->getFeatureItem($header);
                    } else {
                        $item = $this->getArticleContent($header);
                        $item['title'] = $this->getPrefix($cats) . $text;
                        $item['author'] = 'LWN';
                    }
                    if ($item) {
                        $this->items[] = $item;
                    }
                    break;
            }
        }
    }

    private function getPrefix($cats)
    {
        if ($cats[0] === '') {
            return '';
        }
        return '[' . $cats[0] . ($cats[1] !== '' ? '/' . $cats[1] : '') . '] ';
    }

    private function isContentEnd($node, $endClasses)
    {
        if (!$node) {
            return true;
        }
        if (!$node instanceof DOMElement) {
            return false;
        }
        return $node->nodeName === 'h3' || in_array($node->getAttribute('class'), $endClasses);
    }

    private function collectSiblings($start, $endClasses)
    {
        $content = '';
        $node = $start->nextSibling;
        while (!$this->isContentEnd($node, $endClasses)) {
            $content .= $node->C14N();
            $node = $node->nextSibling;
        }
        return $content;
    }

    private function getArticleContent($title)
    {
        $item = [];
        $item['title'] = trim($title->textContent);
        $item['timestamp'] = $this->editionTimeStamp;

        $links = $title->getElementsByTagName('a');
        if ($links->length !== 0) {
            $item['uri'] = urljoin(self::URI, $links->item(0)->getAttribute('href'));
        } else {
            $anchor = $title->previousSibling;
            while ($anchor && !$anchor instanceof DOMElement) {
                $anchor = $anchor->previousSibling;
            }
            if ($anchor && $anchor->nodeName === 'a' && $anchor->getAttribute('name') !== '') {
                $item['uri'] = self::URI . 'Articles/' . $anchor->getAttribute('name') . '/';
            } else {
                $item['uri'] = $this->getURI() . '#' . md5($item['title']);
            }
        }

        $item['content'] = $this->collectSiblings($title, ['Cat1HL', 'Cat2HL', 'Cat3HL']);
        return $item;
    }

    private function getFeatureItem($title)
    {
        $byline = $title->nextSibling;
        while ($byline && !$byline instanceof DOMElement) {
            $byline = $byline->nextSibling;
        }
        if (!$byline) {
            return null;
        }

        switch ($byline->getAttribute('class')) {
            case 'FeatureByline':
                $author = $byline->getElementsByTagName('b')->item(0);
                $author = $author ? trim($author->textContent) : 'LWN';
                break;
            case 'GAByline':
                if (preg_match('/contributed by\s+(.+)/', $byline->textContent, $matches)) {
                    $author = trim($matches[1]);
                } else {
                    $author = 'LWN';
                }
                break;
            default:
                // e.g. the "Welcome to the LWN.net Weekly Edition" intro
                return null;
        }

        $item = $this->getArticleContent($title);
        $item['author'] = $author;
        return $item;
    }

    private function getCat3Item($header, $cats)
    {
        $item = [];
        $item['title'] = $this->getPrefix($cats) . trim($header->textContent);
        $item['uri'] = $this->getURI() . '#' . md5($item['title']);
        $item['timestamp'] = $this->editionTimeStamp;
        $item['author'] = 'LWN';

        $content = '';
        $node = $header->nextSibling;
        while (
            $node && !(
                $node instanceof DOMElement &&
                in_array($node->getAttribute('class'), self::HEADER_CLASSES)
            )
        ) {
            $content .= $node->C14N();
            $node = $node->nextSibling;
        }
        $item['content'] = $content;
        return $item;
    }
}
