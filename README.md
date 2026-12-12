# Self and teacher assessment (mod_selfcompare)

A Moodle activity that puts a participant's self-assessment next to the teacher's assessment, category by category, right after the participant submits.

## How it works
1. **Categories:** In the activity settings the teacher defines any number of categories. Each category has two or more levels, one per line in the format `points | description`, for example `2 | Takes part regularly`.
2. **Teacher assessment first:** On *Enter teacher assessments* the teacher rates every participant in one table (group filter available). Self-assessments that were already submitted are shown below each field.
3. **Self-assessment:** Participants choose one level per category from a drop-down list and submit.
4. **Immediate comparison:** After submitting they see both assessments side by side, with the points per category, the difference and the total. If the teacher has not rated them yet, a note is shown and the comparison fills in later.

## Settings
- **Show points:** show or hide points, differences and totals for participants.
- **Allow changes after submitting:** otherwise the self-assessment is locked once submitted.
- **Grade in gradebook:** teacher assessment, self-assessment, the average of both, or no grade. The maximum grade is the sum of the highest level per category. Letter grades are set up in the gradebook as usual.

## Capabilities
- `mod/selfcompare:submit` – submit a self-assessment (student)
- `mod/selfcompare:rate` – enter teacher assessments and see all self-assessments (teacher, editing teacher, manager)

## Requirements
Moodle 4.5 or later, including Moodle 5.0 to 5.3.

## Installation
Upload the ZIP under *Site administration > Plugins > Install plugins*, or copy the folder to `mod/selfcompare` (Moodle 5.1 and later: `public/mod/selfcompare`) and visit the notifications page.

## Privacy
Ratings are stored per participant and can be exported and deleted via the Moodle privacy API. When a teacher's data is deleted, the ratings they entered remain but are no longer linked to them.

## License
GNU GPL v3 or later. © 2026 Ralf Hagemeister, LERNSTEINE®
