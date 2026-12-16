<?php

require_once __DIR__ . '/functions.php';

/**
 * Script to fetch and cache Drupal release notes from a GitLab compare range.
 */

$project = $argv[1] ?? '';
$from = $argv[2] ?? '';
$to = $argv[3] ?? '';

if (!$project || !$from || !$to) {
  fwrite(STDERR, "Usage: php get_release_notes.php [project] [from] [to]\n");
  fwrite(STDERR, "Example: php get_release_notes.php ai 1.3.3 1.4.x\n");
  exit(1);
}

$issues = [];
$contributors = [];
$organizations = [];
$seen_issues = [];
$unresolved = [];
$project_path = normalize_project_path($project);
$encoded_project = rawurlencode($project_path);
$compare_url = 'https://git.drupalcode.org/api/v4/projects/' . $encoded_project . '/repository/compare?from=' . rawurlencode($from) . '&to=' . rawurlencode($to);

$source = detect_issue_source($encoded_project);
if ($source === NULL) {
  fwrite(STDERR, "ERROR: Could not check where the issues of $project_path live. Check the project name and your network.\n");
  exit(1);
}
echo "Issue source: $source\n";

echo "Fetching compare data: $compare_url\n";
$compare = fetch_json($compare_url);

if (!isset($compare['commits']) || !is_array($compare['commits'])) {
  fwrite(STDERR, "ERROR: Compare response did not include commits. Check that '$from' and '$to' exist.\n");
  exit(1);
}

foreach ($compare['commits'] as $commit) {
  $title = $commit['title'] ?? '';
  $commit_ref = ($commit['short_id'] ?? '') . ' ' . ($commit['web_url'] ?? '');
  $issue_number = extract_issue_number($title);

  if (!$issue_number) {
    $issue_number = find_issue_number_from_commit_details($encoded_project, $commit);
  }

  if (!$issue_number) {
    echo "WARNING: No issue number found for commit $commit_ref: \"$title\". If this commit belongs to a valid issue, add it manually: php add_issue.php $project <issue_number>\n";
    $unresolved[] = "commit $commit_ref \"$title\": no issue number found";
    continue;
  }

  if (isset($seen_issues[$issue_number])) {
    echo "Issue #$issue_number already found, skipping duplicate commit.\n";
    continue;
  }

  echo "Found issue #$issue_number: $title\n";
  $issue = fetch_issue($source, $project_path, $issue_number, $category_mapping);
  if ($issue === NULL || $issue['title'] === '') {
    echo "WARNING: Could not resolve a valid title for issue #$issue_number (commit $commit_ref). The issue may not exist in this project or the page returned an error. If this is a valid issue, add it manually: php add_issue.php $project $issue_number\n";
    $unresolved[] = "issue #$issue_number (commit $commit_ref): could not resolve title";
    continue;
  }

  $issues[] = [
    'issue_number' => $issue_number,
    'title' => $issue['title'],
    'url' => $issue['url'],
    'category' => $issue['category'],
  ];
  $seen_issues[$issue_number] = TRUE;

  // Rate limiting for the drupal.org API.
  sleep(5);
  add_credits_for_issue($issue_number, $issue['credit_source'], $contributors, $organizations);

  write_cache($issues, $contributors, $organizations);
}

write_cache($issues, $contributors, $organizations);

echo "\nSUMMARY: Wrote " . CACHE_FILE . " with " . count($issues) . " issues from " . count($compare['commits']) . " commits (issue source: $source).\n";
echo "UNRESOLVED: " . count($unresolved) . "\n";
foreach ($unresolved as $line) {
  echo "- $line\n";
}
if ($unresolved) {
  echo "Add any real issue with: php add_issue.php $project <issue_number>\n";
}
echo "NEXT: php write_release_notes.php $project $from\n";
