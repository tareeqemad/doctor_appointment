<?php

/**
 * The standard questionnaires (measures) the platform offers, worded and scored exactly as published.
 * PHQ-9 and GAD-7 were developed by Drs. Spitzer, Williams, Kroenke and colleagues with an educational
 * grant from Pfizer; no permission is needed to reproduce, translate, display or distribute them.
 * Check any other instrument's licence before adding it here.
 *
 * code => [name, screens_for, instructions, specialty, items (critical: true marks a safety question), choices (points => label), bands ([min, max, label])]
 */
$overTwoWeeks = [0 => 'Not at all', 1 => 'Several days', 2 => 'More than half the days', 3 => 'Nearly every day'];

return [
    'phq9' => [
        'name' => 'PHQ-9',
        'screens_for' => 'depression',
        'instructions' => 'Over the last 2 weeks, how often have you been bothered by any of the following problems?',
        'specialty' => 'behavioral_health',
        'items' => [
            ['Little interest or pleasure in doing things'],
            ['Feeling down, depressed, or hopeless'],
            ['Trouble falling or staying asleep, or sleeping too much'],
            ['Feeling tired or having little energy'],
            ['Poor appetite or overeating'],
            ['Feeling bad about yourself — or that you are a failure or have let yourself or your family down'],
            ['Trouble concentrating on things, such as reading the newspaper or watching television'],
            ['Moving or speaking so slowly that other people could have noticed? Or the opposite — being so fidgety or restless that you have been moving around a lot more than usual'],
            ['Thoughts that you would be better off dead or of hurting yourself in some way', 'critical' => true],
        ],
        'choices' => $overTwoWeeks,
        'bands' => [[0, 4, 'Minimal'], [5, 9, 'Mild'], [10, 14, 'Moderate'], [15, 19, 'Moderately severe'], [20, 27, 'Severe']],
    ],
    'gad7' => [
        'name' => 'GAD-7',
        'screens_for' => 'anxiety',
        'instructions' => 'Over the last 2 weeks, how often have you been bothered by the following problems?',
        'specialty' => 'behavioral_health',
        'items' => [
            ['Feeling nervous, anxious, or on edge'],
            ['Not being able to stop or control worrying'],
            ['Worrying too much about different things'],
            ['Trouble relaxing'],
            ['Being so restless that it is hard to sit still'],
            ['Becoming easily annoyed or irritable'],
            ['Feeling afraid as if something awful might happen'],
        ],
        'choices' => $overTwoWeeks,
        'bands' => [[0, 4, 'Minimal'], [5, 9, 'Mild'], [10, 14, 'Moderate'], [15, 21, 'Severe']],
    ],
];
