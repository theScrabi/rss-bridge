<?php

class AppleJobsBridge extends BridgeAbstract
{
    const NAME = 'Apple Jobs';
    const URI = 'https://jobs.apple.com';
    const DESCRIPTION = 'Returns job openings from the Apple careers search';
    const MAINTAINER = 'Christian Schabesberger';
    const CACHE_TIMEOUT = 3600;
    const PARAMETERS = [[
        'key' => [
            'name' => 'Search term',
            'exampleValue' => 'Junior Associate',
        ],
        'location' => [
            'name' => 'Location',
            'title' => 'Location slug as used by jobs.apple.com, e.g. germany-DEU or munich-MUN',
            'exampleValue' => 'germany-DEU',
        ],
        'locale' => [
            'name' => 'Locale',
            'defaultValue' => 'de-de',
            'exampleValue' => 'de-de',
        ],
    ]];

    public function collectData(): void
    {
        $html = getContents($this->getURI());

        if (!preg_match('/window\.__staticRouterHydrationData = JSON\.parse\((".*?")\);/s', $html, $m)) {
            throw new \Exception('Could not find job data in page');
        }
        $data = json_decode(json_decode($m[1]), true);
        $results = $data['loaderData']['search']['searchResults'] ?? null;
        if (!is_array($results)) {
            throw new \Exception('Unexpected job data structure');
        }

        foreach ($results as $job) {
            $locations = array_column($job['locations'] ?? [], 'name');
            $team = $job['team']['teamName'] ?? null;

            $content = '';
            if ($locations) {
                $content .= '<p><b>Location:</b> ' . htmlspecialchars(implode(', ', $locations)) . '</p>';
            }
            if ($team) {
                $content .= '<p><b>Team:</b> ' . htmlspecialchars($team) . '</p>';
            }
            $content .= '<p>' . nl2br(htmlspecialchars(trim($job['jobSummary'] ?? ''))) . '</p>';

            $uri = sprintf(
                '%s/%s/details/%s/%s',
                self::URI,
                $this->getLocale(),
                $job['id'],
                $job['transformedPostingTitle'] ?? ''
            );
            if (isset($job['team']['teamCode'])) {
                $uri .= '?team=' . urlencode($job['team']['teamCode']);
            }

            $this->items[] = [
                'uid' => $job['id'],
                'title' => $job['postingTitle'],
                'uri' => $uri,
                'timestamp' => $job['postDateInGMT'] ?? null,
                'content' => $content,
                'categories' => array_filter(array_merge([$team], $locations)),
            ];
        }
    }

    public function getURI(): String
    {
        $query = array_filter([
            'location' => $this->getInput('location'),
            'key' => $this->getInput('key'),
        ]);
        if (!$query) {
            return parent::getURI();
        }
        return self::URI . '/' . $this->getLocale() . '/search?' . http_build_query($query);
    }

    public function getName(): String
    {
        $key = $this->getInput('key');
        return $key ? self::NAME . ': ' . $key : parent::getName();
    }

    private function getLocale()
    {
        $locale = strtolower($this->getInput('locale') ?: 'de-de');
        return preg_match('/^[a-z]{2}-[a-z]{2}$/', $locale) ? $locale : 'de-de';
    }
}
