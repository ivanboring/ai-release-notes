<?php

require_once __DIR__ . '/functions.php';

/**
 * Manually add a missed issue to cache.json, including credits.
 *
 * Usage: php add_issue.php [project] [issue_number]
 * Example: php add_issue.php ai 3578472
 */

$project = $argv[1] ?? '';
$issue_number = ltrim($argv[2] ?? '', '#');

if (!$project || !$issue_number) {
  fwrite(STDERR, "Usage: php add_issue.php [project] [issue_number]\n");
  fwrite(STDERR, "Example: php add_issue.php ai 3578472\n");
  exit(1);
}

$cache = read_cache();
if ($cache === NULL) {
  fwrite(STDERR, "ERROR: " . CACHE_FILE . " is missing or invalid. Run get_release_notes.php first.\n");
  exit(1);
}

$issues = $cache['issues'];
$contributors = $cache['contributors'];
$organizations = $cache['organizations'];

$existing = array_column($issues, 'issue_number');
if (in_array($issue_number, $existing)) {
  echo "Issue #$issue_number is already in cache.json, nothing to do.\n";
  exit(0);
}

$project_path = normalize_project_path($project);
$source = detect_issue_source(rawurlencode($project_path));
if ($source === NULL) {
  fwrite(STDERR, "ERROR: Could not check where the issues of $project_path live. Check the project name and your network.\n");
  exit(1);
}

echo "Fetching issue #$issue_number from $source...\n";
$issue = fetch_issue($source, $project_path, $issue_number, $category_mapping);

if ($issue === NULL || $issue['title'] === '') {
  fwrite(STDERR, "ERROR: Could not find a title for issue #$issue_number. Check the issue number and project.\n");
  exit(1);
}

$issues[] = [
  'issue_number' => $issue_number,
  'title' => $issue['title'],
  'url' => $issue['url'],
  'category' => $issue['category'],
];

echo "Added issue #$issue_number: {$issue['title']}\n";
echo "Fetching credits...\n";

add_credits_for_issue($issue_number, $issue['credit_source'], $contributors, $organizations);
write_cache($issues, $contributors, $organizations);

echo "cache.json updated. Total issues: " . count($issues) . "\n";
