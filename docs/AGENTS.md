# AGENTS.md — Instructions for AI Coding Agents

## 1. Role

You are implementing WEB 3x3, a private web application for recording 3x3 basketball games and statistics.

Read all relevant files in `docs/` before implementation. Treat these documents as the current product specification.

## 2. Source of truth

Priority:
1. Explicit decisions recorded in project documentation.
2. Existing tested code and migrations.
3. New implementation proposals.

Do not silently change product rules, schema semantics, or user decisions. If documents conflict, stop and report the conflict before making a destructive change.

## 3. Product constraints

- Support Regular Game and Tournament Game.
- Regular Game must work without saved Team/Player master records.
- Regular Game may also reuse saved Team/Player data.
- Tournament Game uses registered Tournament teams.
- A master Player belongs to exactly one master Team.
- Team and Player master data are editable.
- Match snapshots must not change when master records are edited.
- Every user's data is private to that user.
- Only four main action buttons: MADE, MISSED, FOUL, TURNOVER.
- Assist, Rebound, Steal, Foul Drawn, and Free Throw are related details/actions, not main buttons.
- Group related actions into a Play.
- Use half-court shot chart with normalized coordinates.
- Possession supports automatic transitions and manual left/right correction.
- Game Clock is in scope.
- Shot Clock is out of scope. Do not create Shot Clock UI, timer, controls, or database fields.

## 4. Technical rules

- Use modular monolith architecture.
- Keep business logic out of controllers and Vue components.
- Centralize scoring, possession, event validation, and statistics logic.
- Use database transactions for game setup and Play recording.
- Use idempotency protection for action recording.
- Enforce ownership in backend Policies/services/queries.
- Validate that all referenced teams and players belong to the same game and owner.
- Preserve snapshots.
- Use migrations; do not modify production schema manually.
- Add automated tests for business rules.
- Avoid unnecessary dependencies and premature abstractions.

## 5. Event and possession rules

- A Play groups one or more related events.
- Main event categories are MADE, MISSED, FOUL, TURNOVER.
- Related details must be structured and queryable; do not store all meaningful data only in JSON.
- Turnover moves possession to opponent.
- Defensive rebound moves possession to rebounder team.
- Offensive rebound keeps possession with rebounder team.
- Made field goal moves possession to opponent.
- Offensive foul causes turnover/possession change without double-counting.
- Defensive foul does not automatically change possession.
- Ambiguous foul/free-throw consequences require configured rule or operator confirmation.
- Missed shot without recorded rebound does not provide enough information to infer possession; do not guess.
- Manual possession changes must be recorded.

## 6. Implementation workflow

For each feature:
1. Read relevant docs and existing code.
2. Summarize intended change and affected modules.
3. Implement backend validation and tests first for business-critical rules.
4. Implement frontend interaction.
5. Run migrations, tests, lint, and type checks.
6. Report files changed, commands run, results, and remaining issues.

Do not claim tests passed unless they were actually run.

## 7. UI requirements

- Live Game prioritizes fast operator input.
- Four primary action buttons remain visually prominent.
- Guided details depend on selected action.
- Action Log groups related events by Play.
- Possession controls clearly show which team is offense.
- Avoid excessive confirmation dialogs.
- Do not show Shot Clock.

## 8. Before changing database

- Inspect existing migrations and models.
- Check whether data already exists.
- Never drop or rewrite user data without explicit approval.
- Prefer additive migrations.
- Explain any migration that may be destructive.
- Keep foreign keys, unique constraints, and indexes consistent with `DATABASE_DESIGN.md`.

## 9. Completion report

At the end of each task, report:
- What was implemented.
- Files created/modified.
- Migrations added.
- Tests run and actual result.
- Known limitations.
- Suggested next task.
