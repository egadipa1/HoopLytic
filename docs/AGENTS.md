# AGENTS.md — Instructions for AI Coding Agents

## 1. Role

You are implementing WEB 3x3, a private web application for recording 3x3 basketball games, box scores, shot charts, and statistics.

Read all relevant files in `docs/` before implementation. Treat these documents as the official product and technical specification.

## 2. Source of Truth

Priority:
1. Explicit decisions recorded in `docs/` documentation.
2. Existing project configuration (`composer.json`, `package.json`, `.env`).
3. New implementation proposals approved by the user.

Do not silently change product rules, schema semantics, or architectural decisions. If documents conflict or questions arise, stop and report them before writing or modifying code.

## 3. Product & Business Constraints

- **Technology Stack**: Use **Laravel 13**, **Inertia.js v3**, **Vue 3 Composition API**, **TypeScript**, **Tailwind CSS v4**, **Reka UI / shadcn-vue**, **Laravel Wayfinder**, and **PostgreSQL**.
  - **PROHIBITED**: Do not design or create a decoupled SPA, Bootstrap 5, Axios, or Pinia architecture.
  - Utilize existing authentication provided by the starter kit.
- **Database Naming**: Use `basketball_teams` for the basketball team entity.
  - **DO NOT** drop, alter, or repurpose the existing starter kit `teams` (workspace) table.
- **Game Modes**: Support both Regular Game and Tournament Game.
  - Regular Game must work without saved master teams/players (support temporary teams/players snapshot).
  - Regular Game may also reuse saved `basketball_teams` and `players`.
  - Tournament Game uses registered `tournament_basketball_teams`.
- **Roster & Snapshot Rules**:
  - A master `Player` belongs to exactly one master `BasketballTeam`.
  - Editing master data must not change historical game snapshots (`game_teams`, `game_players`, `game_officials`).
  - Every user's data is private to that user (enforced via backend Policies).
- **Four Primary Actions Only**:
  - Only `MADE`, `MISSED`, `FOUL`, and `TURNOVER` are primary action buttons on the UI.
  - Assist, Rebound, Steal, Foul Drawn, and Free Throw are related details, **never primary buttons**.
- **Game Events Schema**:
  - Use a single table `game_events`.
  - Rows with `event_role = 'PRIMARY'` **must** have a non-null `event_type` (`MADE`, `MISSED`, `FOUL`, `TURNOVER`).
  - Rows for related actions (`ASSIST`, `REBOUND`, `STEAL`, `FOUL_DRAWN`, `FREE_THROW`) **must** have `event_type = NULL`.
  - Both primary and related events belong to the same `game_play`.
- **FIBA 3x3 Win Conditions**:
  - Reaching 21 points or more in regulation triggers a win alert.
  - Regulation ending in a tie triggers Overtime.
  - First team to score 2 points in Overtime triggers an overtime win alert.
  - **Human-in-the-Loop**: Always prompt the operator for confirmation before finalizing/locking the game.
- **Shot Chart**:
  - Half-court 3x3 with normalized coordinates ($0–100$).
  - **Operator selects the shot value** (1 or 2 points). Coordinates are purely for visualization and spatial zone stats; do not auto-determine point value from coordinates in MVP.
- **Game Clock**:
  - Managed via `clock_remaining_seconds`, `clock_running`, and `clock_updated_at`.
  - Must recover accurately after browser reload without saving to database every second.
- **Shot Clock**:
  - **Out of scope**. Do not create Shot Clock UI, controls, timers, or database fields.

## 4. Technical Rules & Architecture

- Use a Modern Monolith structure (frontend in `resources/js/`).
- Keep business logic out of controllers and Vue components; centralize in dedicated Services and Actions (`app/Actions/`, `app/Services/PossessionEngine`, `app/Services/StatisticsService`).
- Use database transactions (`DB::transaction`) for game setup and play/event recording.
- Enforce ownership in backend Policies and scoped Eloquent queries. Never trust `user_id` from client payloads.
- Preserve snapshots immutability.
- Add automated tests (Pest PHP) for all critical business rules.

## 5. Event and Possession Rules

- A Play groups one or more related events.
- Turnover moves possession to the opponent.
- Defensive rebound moves possession to the rebounder's team.
- Offensive rebound keeps possession with the rebounder's team.
- Made field goal moves possession to the opponent.
- Offensive foul moves possession to the opponent without double-counting fouls or turnovers.
- Defensive foul does not automatically change possession.
- Missed shot without recorded rebound does not provide enough information to infer possession; do not guess.
- All possession changes must be recorded in `game_possession_changes`.

## 6. Implementation Workflow

For each feature:
1. Read relevant docs in `docs/` and inspect existing code.
2. Summarize intended changes and affected files.
3. Implement backend validation, models, and tests first.
4. Implement Vue components with Inertia.js v3 and Tailwind CSS v4.
5. Run migrations, Pint, and Pest tests.
6. Report files changed, tests run, and results.

Do not claim tests passed unless they were actually executed and passed.
