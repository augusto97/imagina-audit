<?php
return [
    // Job labels and descriptions
    'drain_queue.label'       => 'Audit queue drain',
    'drain_queue.description' => 'Pulls pending jobs from the queue and processes them. Every few minutes.',
    'cleanup.label'           => 'Daily cleanup',
    'cleanup.description'     => 'Purges expired rate-limits, stale cache and (if enabled) old reports.',
    'vacuum.label'            => 'SQLite vacuum',
    'vacuum.description'      => 'Compacts the DB and optimizes indexes. Weekly.',
    'update_vulnerabilities.label'       => 'Vulnerability database update',
    'update_vulnerabilities.description' => 'Syncs the local CVE database. Recommended daily.',
    'refresh_plugin_vault.label'         => 'Internal scan plugin',
    'refresh_plugin_vault.description'   => 'Checks for new wp-snapshot releases on GitHub. Monthly.',

    // Statuses / messages
    'msg.never'    => 'Has never run',
    'msg.soon'     => 'Will run by itself on one of the next queue passes',
    'msg.ok'       => 'Running on time',
    'msg.warning'  => 'Overdue (the system cron may not be configured)',
    'msg.critical' => 'Has not run for a long time — the system cron is not working',

    // Human intervals
    'unit.seconds'     => '{{count}} s',
    'unit.seconds_one' => '{{count}} s',
    'unit.minutes'     => '{{count}} min',
    'unit.minutes_one' => '{{count}} min',
    'unit.hours'       => '{{count}} h',
    'unit.hours_one'   => '{{count}} h',
    'unit.days'        => '{{count}} days',
    'unit.days_one'    => '1 day',
    'unit.weeks'       => '{{count}} weeks',
    'unit.weeks_one'   => '1 week',
    'every.day'        => 'day',
    'every.week'       => 'week',
    'every.month'      => 'month',
];
