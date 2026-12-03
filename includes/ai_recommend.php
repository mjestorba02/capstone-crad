<?php
/*
|--------------------------------------------------------------------------
| AI CAPABILITY 2 – AI-BASED ADVISER RECOMMENDATION (Module 2)
|--------------------------------------------------------------------------
| CRADRevised.pdf, Module 2 and section 6:
| - Analyze research title, abstract, topic and relevant research details
| - Match research topics with adviser expertise and specialization
| - Consider recorded research experience, current workload and availability
| - Provide ranked adviser recommendations with reasons for each
| - Flag possible workload or schedule concerns for human review
|
| The AI recommends only. Authorized CRAD personnel make the final adviser
| assignment; panel assignments also remain with authorized personnel.
*/

function crad_ai_reco_presets(): array
{
    return [
        'balanced' => ['label' => 'Best overall match', 'description' => 'Balances topic fit, experience, workload, availability and program fit.',
            'weights' => ['expertise' => 30, 'specialization' => 25, 'experience' => 10, 'workload' => 15, 'availability' => 10, 'affinity' => 10]],
        'expertise' => ['label' => 'Match by expertise', 'description' => 'Prioritizes topic keywords found in the adviser\'s recorded expertise and research experience.',
            'weights' => ['expertise' => 45, 'specialization' => 20, 'experience' => 10, 'workload' => 10, 'availability' => 10, 'affinity' => 5]],
        'specialization' => ['label' => 'Match by specialization', 'description' => 'Prioritizes the adviser\'s stated specialization.',
            'weights' => ['expertise' => 20, 'specialization' => 45, 'experience' => 10, 'workload' => 10, 'availability' => 10, 'affinity' => 5]],
        'experience' => ['label' => 'Prioritize experience', 'description' => 'Gives more weight to years of experience and completed advising.',
            'weights' => ['expertise' => 20, 'specialization' => 15, 'experience' => 35, 'workload' => 10, 'availability' => 10, 'affinity' => 10]],
        'workload' => ['label' => 'Balance workload', 'description' => 'Prioritizes available advisers with the lowest current load.',
            'weights' => ['expertise' => 20, 'specialization' => 15, 'experience' => 5, 'workload' => 40, 'availability' => 15, 'affinity' => 5]],
    ];
}

function crad_ai_tokens(string $text): array
{
    $text = strtolower($text);
    $concepts = [
        'artificial intelligence' => 'artificialintelligence', 'machine learning' => 'machinelearning',
        'internet of things' => 'internetofthings', 'deep learning' => 'deeplearning',
        'natural language processing' => 'nlp', 'data analytics' => 'dataanalytics', 'data science' => 'datascience',
        'information systems' => 'informationsystems', 'web development' => 'webdevelopment',
        'mobile application' => 'mobileapp', 'mobile applications' => 'mobileapp', 'mobile app' => 'mobileapp',
        'cyber security' => 'cybersecurity', 'user experience' => 'ux', 'computer vision' => 'computervision',
        'ai' => 'artificialintelligence', 'ml' => 'machinelearning', 'iot' => 'internetofthings',
    ];
    foreach ($concepts as $alias => $concept) {
        $text = preg_replace('/\b' . preg_quote($alias, '/') . '\b/', $concept, $text) ?? $text;
    }
    $parts = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stop = ['and', 'the', 'for', 'with', 'from', 'into', 'using', 'based', 'system', 'systems', 'study', 'research',
        'development', 'design', 'implementation', 'analysis', 'application', 'of', 'in', 'on', 'to', 'by', 'a', 'an',
        'its', 'that', 'this', 'their', 'will', 'are', 'was', 'be', 'or', 'as', 'at', 'it', 'is', 'students', 'student',
        'proposed', 'aims', 'aim', 'objective', 'objectives', 'project'];
    $short = ['it', 'ux', 'ui', 'vr', 'ar', 'db', 'cs', 'qa', 'nlp', 'qr'];

    return array_values(array_unique(array_filter(
        $parts,
        static fn($word) => (strlen($word) > 2 || in_array($word, $short, true)) && !in_array($word, $stop, true)
    )));
}

function crad_ai_term_label(string $term): string
{
    return [
        'artificialintelligence' => 'artificial intelligence', 'machinelearning' => 'machine learning',
        'internetofthings' => 'internet of things', 'deeplearning' => 'deep learning', 'dataanalytics' => 'data analytics',
        'datascience' => 'data science', 'informationsystems' => 'information systems', 'webdevelopment' => 'web development',
        'mobileapp' => 'mobile applications', 'computervision' => 'computer vision', 'nlp' => 'natural language processing',
    ][$term] ?? $term;
}

/** Weighted keyword match of the research topic against an adviser profile field. */
function crad_ai_match(array $sources, ?string $profile): array
{
    $weights = ['keywords' => 3.0, 'title' => 2.0, 'category' => 2.0, 'objectives' => 0.8, 'abstract' => 0.5];
    $limits = ['keywords' => 24, 'title' => 24, 'category' => 12, 'objectives' => 16, 'abstract' => 16];
    $weighted = [];
    foreach ($weights as $source => $weight) {
        foreach (array_slice(crad_ai_tokens((string) ($sources[$source] ?? '')), 0, $limits[$source]) as $token) {
            $weighted[$token] = max($weighted[$token] ?? 0, $weight);
        }
    }
    $profileTokens = crad_ai_tokens((string) $profile);
    if (!$weighted || !$profileTokens) {
        return ['score' => null, 'matches' => []];
    }
    $matches = array_values(array_intersect(array_keys($weighted), $profileTokens));
    $matched = array_sum(array_intersect_key($weighted, array_fill_keys($matches, true)));
    // A strong topic match rarely covers every word of a long abstract: scale so that
    // matching the most important terms (keywords/title/category) can reach 100.
    $core = array_sum(array_filter($weighted, static fn($w) => $w >= 2.0)) ?: array_sum($weighted);

    return ['score' => (int) min(100, round(($matched / max(1, $core)) * 100)), 'matches' => $matches];
}

/** Current workload per adviser profile. */
function crad_adviser_workloads(): array
{
    $pdo = crad_db();
    $rows = [];
    foreach ($pdo->query(
        "SELECT rpa.adviser_id, COUNT(*) AS n FROM research_proposal_advisers rpa
         JOIN research_proposal_submissions p ON p.id = rpa.proposal_id
         WHERE p.status <> 'Completed' AND p.archived_at IS NULL GROUP BY rpa.adviser_id"
    ) as $row) {
        $rows[(int) $row['adviser_id']]['advisees'] = (int) $row['n'];
    }
    foreach ($pdo->query(
        "SELECT rpa.adviser_id, COUNT(*) AS n FROM research_proposal_advisers rpa
         JOIN research_proposal_submissions p ON p.id = rpa.proposal_id
         WHERE p.status = 'Completed' GROUP BY rpa.adviser_id"
    ) as $row) {
        $rows[(int) $row['adviser_id']]['completed'] = (int) $row['n'];
    }
    foreach ($pdo->query(
        "SELECT rpp.adviser_id, COUNT(*) AS n FROM research_proposal_panelists rpp
         JOIN research_proposal_submissions p ON p.id = rpp.proposal_id
         WHERE p.status <> 'Completed' AND p.archived_at IS NULL GROUP BY rpp.adviser_id"
    ) as $row) {
        $rows[(int) $row['adviser_id']]['panels'] = (int) $row['n'];
    }
    foreach ($pdo->query(
        "SELECT dp.adviser_id, COUNT(DISTINCT ds.id) AS n FROM defense_panelists dp
         JOIN defense_schedules ds ON ds.id = dp.defense_id
         WHERE dp.adviser_id IS NOT NULL AND ds.status IN ('Pending', 'Scheduled', 'Confirmed', 'Rescheduled')
           AND ds.defense_date >= CURDATE() GROUP BY dp.adviser_id"
    ) as $row) {
        $rows[(int) $row['adviser_id']]['defenses'] = (int) $row['n'];
    }

    return $rows;
}

/** Unavailability windows that overlap [from, to], per adviser. */
function crad_adviser_unavailability(string $from, string $to): array
{
    $statement = crad_db()->prepare('SELECT * FROM adviser_unavailability WHERE date_to >= ? AND date_from <= ? ORDER BY date_from');
    $statement->execute([$from, $to]);
    $rows = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[(int) $row['adviser_id']][] = $row;
    }

    return $rows;
}

/**
 * Ranked adviser (or panel) recommendations for a research topic.
 * $project keys: title, keywords, category, abstract, objectives, program_id, department_id, id (optional)
 * $role: 'adviser' or 'panel'. $exclude: adviser IDs to leave out (e.g. the adviser when choosing panel members).
 */
function crad_ai_recommend(array $project, string $preset = 'balanced', string $role = 'adviser', array $exclude = []): array
{
    $presets = crad_ai_reco_presets();
    $weights = ($presets[$preset] ?? $presets['balanced'])['weights'];
    $sources = [
        'title' => (string) ($project['title'] ?? ''),
        'keywords' => (string) ($project['keywords'] ?? ''),
        'category' => (string) ($project['category'] ?? ''),
        'abstract' => (string) ($project['abstract'] ?? ''),
        'objectives' => (string) ($project['objectives'] ?? ''),
    ];
    if (!array_filter($sources, static fn($text) => crad_ai_tokens($text) !== [])) {
        return [];
    }

    $advisers = crad_db()->query(
        "SELECT a.*, ap.code AS program_code, ap.name AS program_name, d.name AS department_name
         FROM advisers a
         LEFT JOIN academic_programs ap ON ap.id = a.program_id
         LEFT JOIN departments d ON d.id = a.department_id
         WHERE a.status = 'Active' ORDER BY a.name"
    )->fetchAll(PDO::FETCH_ASSOC);
    $workloads = crad_adviser_workloads();
    $windowEnd = date('Y-m-d', strtotime('+45 days'));
    $unavailable = crad_adviser_unavailability(date('Y-m-d'), $windowEnd);
    $exclude = array_map('intval', $exclude);
    $results = [];

    foreach ($advisers as $adviser) {
        $adviserId = (int) $adviser['id'];
        if (in_array($adviserId, $exclude, true)) {
            continue;
        }
        $load = $workloads[$adviserId] ?? [];
        $advisees = (int) ($load['advisees'] ?? 0);
        $panels = (int) ($load['panels'] ?? 0);
        $defenses = (int) ($load['defenses'] ?? 0);
        $completed = (int) ($load['completed'] ?? 0);
        $maxAdvisees = max(1, (int) $adviser['max_advisees']);
        $maxPanels = max(1, (int) $adviser['max_panels']);

        $expertise = crad_ai_match($sources, trim($adviser['expertise'] . ' ' . $adviser['research_experience']));
        $specialization = crad_ai_match($sources, $adviser['specialization']);

        $experience = null;
        if ($adviser['years_experience'] !== null) {
            $experience = min(100, ((int) $adviser['years_experience'] / 20) * 100 + min(20, $completed * 5));
        }

        $capacityUsed = $role === 'panel' ? $panels / $maxPanels : $advisees / $maxAdvisees;
        $workload = (int) round(max(0, 100 * (1 - $capacityUsed) - $defenses * 5));

        $availability = ['Available' => 100, 'Limited' => 55, 'On Leave' => 0, 'Unavailable' => 0][$adviser['availability_status']] ?? 100;
        $windows = $unavailable[$adviserId] ?? [];
        if ($windows && $availability > 40) {
            $availability -= 30;
        }

        $affinity = null;
        if (!empty($project['program_id']) && $adviser['program_id']) {
            $affinity = (int) $project['program_id'] === (int) $adviser['program_id'] ? 100 : 30;
        }
        if ($affinity !== 100 && !empty($project['department_id']) && $adviser['department_id']) {
            $affinity = max((int) $affinity, (int) $project['department_id'] === (int) $adviser['department_id'] ? 75 : 30);
        }

        $factors = [
            'expertise' => $expertise['score'], 'specialization' => $specialization['score'], 'experience' => $experience,
            'workload' => $workload, 'availability' => $availability, 'affinity' => $affinity,
        ];
        $total = 0.0;
        $covered = 0;
        foreach ($weights as $key => $weight) {
            if ($factors[$key] !== null) {
                $total += $factors[$key] * $weight;
                $covered += $weight;
            }
        }
        $score = (int) round($total / 100);
        $coverage = (int) round($covered / array_sum($weights) * 100);

        // Reasons for the recommendation.
        $reasons = [];
        if ($expertise['matches']) {
            $reasons[] = 'Expertise/experience matches: ' . implode(', ', array_map('crad_ai_term_label', array_slice($expertise['matches'], 0, 6))) . '.';
        }
        if ($specialization['matches']) {
            $reasons[] = 'Specialization "' . $adviser['specialization'] . '" fits the topic.';
        }
        if (!$expertise['matches'] && !$specialization['matches']) {
            $reasons[] = 'No direct topic match in the recorded expertise or specialization.';
        }
        if ($adviser['years_experience'] !== null) {
            $reasons[] = (int) $adviser['years_experience'] . ' years of experience' . ($completed ? ', ' . $completed . ' completed advisee project(s)' : '') . '.';
        }
        $reasons[] = $role === 'panel'
            ? 'Panel load: ' . $panels . ' of ' . $maxPanels . ' active panel assignments.'
            : 'Advising load: ' . $advisees . ' of ' . $maxAdvisees . ' allowed active projects.';
        if ($affinity === 100) {
            $reasons[] = 'Same academic program (' . ($adviser['program_code'] ?: $adviser['program_name']) . ').';
        } elseif ($affinity === 75) {
            $reasons[] = 'Same department (' . $adviser['department_name'] . ').';
        }

        // Concerns for human review.
        $flags = [];
        if ($role !== 'panel' && $advisees >= $maxAdvisees) {
            $flags[] = 'At or over advising capacity (' . $advisees . '/' . $maxAdvisees . ').';
        } elseif ($role === 'panel' && $panels >= $maxPanels) {
            $flags[] = 'At or over panel capacity (' . $panels . '/' . $maxPanels . ').';
        } elseif ($capacityUsed >= 0.8) {
            $flags[] = 'High workload: ' . (int) round($capacityUsed * 100) . '% of capacity used.';
        }
        if (in_array($adviser['availability_status'], ['On Leave', 'Unavailable', 'Limited'], true)) {
            $flags[] = 'Availability: ' . $adviser['availability_status'] . ($adviser['availability_notes'] ? ' – ' . $adviser['availability_notes'] : '') . '.';
        }
        foreach ($windows as $window) {
            $flags[] = 'Unavailable ' . crad_date($window['date_from']) . ' – ' . crad_date($window['date_to']) . ($window['reason'] ? ' (' . $window['reason'] . ')' : '') . ': check schedule conflicts.';
        }
        if ($defenses >= 3) {
            $flags[] = $defenses . ' upcoming defenses already scheduled.';
        }
        if (trim((string) $adviser['expertise']) === '' || trim((string) $adviser['specialization']) === '' || $adviser['years_experience'] === null) {
            $flags[] = 'Profile incomplete (expertise, specialization or experience missing): the score uses partial data (' . $coverage . '% of factors).';
        }

        $results[] = [
            'adviser' => $adviser,
            'score' => $score,
            'coverage' => $coverage,
            'factors' => $factors,
            'weights' => $weights,
            'reasons' => $reasons,
            'flags' => $flags,
            'load' => ['advisees' => $advisees, 'panels' => $panels, 'defenses' => $defenses, 'max_advisees' => $maxAdvisees, 'max_panels' => $maxPanels],
            'blocked' => in_array($adviser['availability_status'], ['On Leave', 'Unavailable'], true),
        ];
    }

    usort($results, static function ($a, $b) {
        return [$a['blocked'] ? 1 : 0, -$a['score'], -($a['factors']['expertise'] ?? -1), $a['load']['advisees'], $a['adviser']['name']]
            <=> [$b['blocked'] ? 1 : 0, -$b['score'], -($b['factors']['expertise'] ?? -1), $b['load']['advisees'], $b['adviser']['name']];
    });

    return $results;
}
