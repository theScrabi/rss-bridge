<?php

class GoogleCareersBridge extends BridgeAbstract
{
    const NAME = 'Google Careers';
    const URI = 'https://www.google.com/about/careers/applications/jobs/results/';
    const DESCRIPTION = 'Returns job openings from the Google careers search';
    const MAINTAINER = 'Christian Schabesberger';
    const CACHE_TIMEOUT = 3600;

    private const LEVELS = [
        'level_intern' => 'INTERN_AND_APPRENTICE',
        'level_early' => 'EARLY',
        'level_mid' => 'MID',
        'level_advanced' => 'ADVANCED',
        'level_director' => 'DIRECTOR_PLUS',
    ];

    const PARAMETERS = [[
        'q' => [
            'name' => 'Search term',
            'exampleValue' => 'software engineer',
        ],
        'location' => [
            'name' => 'Location',
            'exampleValue' => 'Munich Germany',
        ],
        'level_intern' => [
            'name' => 'Internship & apprenticeship',
            'type' => 'checkbox',
        ],
        'level_early' => [
            'name' => 'Early career',
            'type' => 'checkbox',
        ],
        'level_mid' => [
            'name' => 'Mid-level',
            'type' => 'checkbox',
        ],
        'level_advanced' => [
            'name' => 'Advanced',
            'type' => 'checkbox',
        ],
        'level_director' => [
            'name' => 'Director+',
            'type' => 'checkbox',
        ],
    ]];

    public function collectData(): void
    {
        $html = getContents($this->getURI());

        $pattern = "/AF_initDataCallback\(\{key: 'ds:1', hash: '[^']*', data:(.*?), sideChannel: \{\}\}\);<\/script>/s";
        if (!preg_match($pattern, $html, $m)) {
            throw new \Exception('Could not find job data in page');
        }
        $data = json_decode($m[1], true);
        if (!is_array($data)) {
            throw new \Exception('Unexpected job data structure');
        }

        // No matches: Google sends [null, null, 0, 20] instead of an empty list
        foreach ($data[0] ?? [] as $job) {
            $id = $job[0];
            $title = $job[1];
            $locations = array_column($job[9] ?? [], 0);

            $content = '';
            if ($job[7] ?? null) {
                $content .= '<p><b>Company:</b> ' . htmlspecialchars($job[7]) . '</p>';
            }
            if ($locations) {
                $content .= '<p><b>Locations:</b> ' . htmlspecialchars(implode('; ', $locations)) . '</p>';
            }
            foreach ([10 => 'About the job', 3 => 'Responsibilities', 4 => 'Qualifications'] as $idx => $heading) {
                if (!empty($job[$idx][1])) {
                    $content .= '<h3>' . $heading . '</h3>' . $job[$idx][1];
                }
            }

            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');

            $this->items[] = [
                'uid' => $id,
                'title' => $title,
                'uri' => self::URI . $id . '-' . $slug,
                // [12] = created, [14] = published (unix seconds, nanos)
                'timestamp' => $job[14][0] ?? $job[12][0] ?? null,
                'content' => $content,
                'categories' => $locations,
            ];
        }
    }

    public function getURI(): String
    {
        $params = array_filter([
            'q' => $this->getInput('q'),
            'location' => $this->getInput('location'),
        ]);
        foreach (self::LEVELS as $input => $level) {
            if ($this->getInput($input)) {
                $params[] = 'target_level=' . $level;
            }
        }
        if (!$params) {
            return parent::getURI();
        }

        // Build manually: target_level may appear several times
        $query = [];
        foreach ($params as $key => $value) {
            $query[] = is_int($key) ? $value : $key . '=' . rawurlencode($value);
        }
        return self::URI . '?' . implode('&', $query);
    }

    public function getName(): String
    {
        $location = $this->getInput('location');
        return $location ? self::NAME . ': ' . $location : parent::getName();
    }
}
