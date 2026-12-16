# AGENTS.md

Instructions for AI coding agents (Claude Code, Codex, Cursor and others) using this repository. Humans: see `readme.md`.

## What this does

It generates release notes for a drupal.org project between two git refs. It credits everyone with a drupal.org contribution credit on each issue, not only code authors.

It needs PHP 8 with the curl extension. There's no build step, and you don't need Chrome.

## Workflow

Run the scripts with `php`. They work from any directory and always read and write `cache.json` in the repository root.

```bash
php get_release_notes.php <project> <from> <to>     # 1. fetch issues and credits into cache.json
php add_issue.php <project> <issue_number>         # 2. only for real issues step 1 missed
php write_release_notes.php <project> <from>       # 3. plain text notes
php write_release_notes.php <project> <from> 1     # 3. HTML notes
```

- `project`: the drupal.org machine name, e.g. `ai`, `webform`, `drupal`.
- `from`: the previous release tag, e.g. `1.5.1`.
- `to`: the new release tag. Use the branch (e.g. `1.5.x`) only when the tag doesn't exist yet. A branch keeps moving and pulls in issues from the next release.

## Things to know

- **Slow on purpose.** Step 1 waits 5 seconds per issue to respect the drupal.org API rate limit. Budget roughly 10 seconds per commit, and run it with a long timeout or in the background.
- **One release at a time.** Every run of `get_release_notes.php` overwrites `cache.json`. Finish all three steps for one version before starting the next.
- **The issue source is detected per project.** If the project has GitLab issues, the scripts use git.drupalcode.org work items. If not, they use the drupal.org issue queue. The first line of output says which: `Issue source: gitlab` or `Issue source: drupalorg`.

## Reading the output

`get_release_notes.php` ends with a block you can parse:

```text
SUMMARY: Wrote /path/to/cache.json with 8 issues from 54 commits (issue source: drupalorg).
UNRESOLVED: 2
- commit 738aa308 https://git.drupalcode.org/... "Merge branch ...": no issue number found
- issue #185837 (commit 815e20a1 https://git.drupalcode.org/...): could not resolve title
Add any real issue with: php add_issue.php webform <issue_number>
NEXT: php write_release_notes.php webform 6.3.1
```

For each `UNRESOLVED` line:

- **No issue number found:** open the commit URL and its MR. If it belongs to a real issue of this project, run `php add_issue.php <project> <issue_number>`. Skip version bumps, "Back to dev" and merge commits.
- **Could not resolve title:** the number didn't match an issue of this project. It may be a typo, another project's issue, or a private security issue. Don't add it unless you can confirm it's a public issue of this project.
- Several code commits with no issue and no MR on the release date usually mean a security release. Report them to the maintainer and don't guess issues for them.

`write_release_notes.php` prints only the notes to stdout, so you can capture its output as is. Errors go to stderr.

Exit codes: `0` means success. Unresolved items still exit `0`, so read the `UNRESOLVED` count. `1` means bad arguments, a missing or invalid `cache.json`, or a failed API lookup.

## Rules

- Never hand-edit titles, categories or credits in `cache.json`. If something is wrong, fix the cause or report it.
- Never post anything to drupal.org or GitLab, and never create tags. Hand the notes to the maintainer.
- Delete `cache.json` when you're done.
