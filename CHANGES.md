# Changelog

## 1.0.3 (2026-12-30)
Changes after the Moodle plugins directory review:
- LICENSE file with the GNU GPL v3 in the plugin root.
- Separate groups: on the page for teacher assessments, a user without "Access all groups" sees only members of their own groups; a user without a group sees no participants.
- Privacy export also contains the assessments a user entered for other participants.
- Editing the settings keeps assessments with their category: categories are matched by id, levels by label, so removing or moving one no longer moves ratings to another item.
- Participants whose last rating was removed get their grade cleared in the gradebook.

## 1.0.2 (2026-12-12)
- First public release in the Moodle plugins directory.
- PHPUnit and Behat tests, GitHub Actions workflow for Moodle 4.5 to 5.3.
- German strings moved to AMOS (lang.moodle.org).

## 1.0.1 (2026-12-12)
- Activity name without ampersand ("Self and teacher assessment").

## 1.0.0 (2026-12-12)
- Self-assessment and teacher assessment per category with immediate comparison after submitting.
- Teacher page to enter assessments for all participants in advance, with group filter.
- Grade to gradebook: teacher, self, average or none.
- Privacy API, backup and restore, course reset.
