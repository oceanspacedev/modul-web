# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Laravel 13 (PHP 8.3+) training/learning portal: trainers run trainings (pretest → session → attendance → evaluation → posttest), manage videos, documents and learning modules with quizzes, and participants take part through a WhatsApp-delivered portal link. Server-rendered Blade only (no JS framework; Vite just builds `resources/css/app.css`). UI text, comments, route names and many identifiers are in Indonesian (`divisi`, `panduan`, `modul-saya`, `rekap-nilai`); keep new user-facing text in Indonesian.

Note: `C:\Users\AHTAR\AGENTS.md` (pulled in by the parent `CLAUDE.md`) contains Next.js agent rules. They do not apply to this repo.

## Commands

```bash
composer setup                 # install, copy .env, key:generate, migrate, npm install + build
composer dev                   # local dev (php artisan dev)
composer test                  # config:clear + php artisan test (full suite)
php artisan test --filter=TrainingEvaluationTest                # one test class
php artisan test --filter='TrainingEvaluationTest::test_name'   # one test method
vendor/bin/pint                # format (CI runs `vendor/bin/pint --test`)
npm run build                  # build assets
```

CI (`.github/workflows/ci.yml`) runs on PHP 8.3/8.4/8.5: `composer validate --strict`, `composer audit`, `pint --test`, `composer test`, then `config:cache`, `route:cache`, `view:cache` must succeed (so no closures in routes/config that break caching). The asset job runs `npm audit` and `npm run build`.

## Branches and commits

- Work branches come from `staging` (`feat/<scope>`, `fix/<scope>`, `docs/<scope>`) and PR into `staging`. `main` is production and only accepts PRs **from `staging`** (enforced by `.github/workflows/pr-to-main.yml`). Never target `main` directly.
- Commit subjects are conventional-style (`feat:`, `fix:`, `docs:`), written in plain English describing the user-visible effect, with a body explaining what changed and why.

## Tests

- `tests/TestCase.php` uses `RefreshDatabase` and seeds `Tests\Support\TestDatabaseSeeder` (area/divisi id 1, system roles, catalog permissions and built-in jabatan, an `admin` Super Admin). Factory states: `staff()` / `jabatan('MANAGER')` set the jabatan (role stays `User`), `admin()` is a Super Admin, `areaAdmin()` an Admin with its own area, `trainer()` adds the Trainer role, `roles(...)` replaces the roles. It **refuses to run** unless the DB is in-memory SQLite (set in `phpunit.xml`), so don't point tests at MySQL.
- `Http::preventStrayRequests()` is on and the WhatsApp gateway is faked to `whatsapp.test`; any other outgoing HTTP (e.g. Gemini, OpenAI, Anthropic) must be faked in the test.
- Queue is `sync` in tests, so background jobs run inline.
- Nearly all coverage is feature tests in `tests/Feature/` (training lifecycle, quiz modes, portal journey, imports/exports, AI, security).

## Architecture

### Access control (three layers)
1. **System roles and permissions** (Peran & Hak Akses, `/roles`, `RoleController`): built to work like filament-shield in the sibling Filament apps, without Filament. A role (`App\Models\Role`, Spatie) is an access role in this app, **not** a job title; a user may hold several and gets the union of their permissions. `App\Support\Access\PermissionCatalog` is the only source of permission names, in shield form `Action:Subject` (`ViewAny:Training`, `Update:Role`, `Access:OdReport`), grouped into the three tabs of the role form: resources (Data), pages (Halaman), custom (Khusus). To add a permission, add it to the catalog and use the name in a policy, `#[Authorize]` or `@can`; its row is created by `PermissionCatalog::sync()` (seeder, `php artisan access:sync`, or the first time it is ticked on the role form). `Role::SYSTEM` roles (`Super Admin`, `Admin`, `User`) are used by name in code, so they cannot be renamed or deleted; `Trainer`, `OD Staff` and `OD Leader` are ordinary seeded roles. Every new user gets `User` (`User::created`, like shield's panel_user). Only a Super Admin grants or edits `Super Admin` / `Admin`, and one Super Admin always remains: `App\Support\Access\RoleAssignment` holds those rules for both the user form and the role members page. `php artisan access:super-admin <user>` promotes a user from the terminal.
2. **Policies** (`app/Policies`) authorize Training, Video, Document, LearningModule, User, Role and VideoComment; each policy method checks its own permission. Master data controllers use `#[Authorize('ViewAny:Area', only: ['index'])]` style attributes. Check permissions through the gate (`can`, `@can`, policies), never `checkPermissionTo()` outside a policy: Super Admin has no permission rows and passes only through `Gate::before`.
3. **Data scope**: `DataAccessService` limits which employees a user can see by business unit (`areas` / `users.area_id`). Super Admin sees everything. `Admin` sees only areas in `user_area_access` (chosen on the user form) plus their team. Everyone else sees only their team via `ApprovalScopeService` (approval line, direct reports + one level down). This mirrors the sibling DnD app.

`Gate::before` in `AppServiceProvider` grants every ability to `isAdministrator()` users (the Super Admin role). Pengaturan AI, Pengaturan Helpdesk, Horizon, the log viewer and user import/sync stay Super Admin only and are not in the catalog. Browser 403s are turned into a redirect back with an Indonesian flash message (`bootstrap/app.php`).

**Jabatan is separate from roles.** `App\Models\Jabatan` (`jabatans`, `users.jabatan_id`, master page `/jabatan`) is the employee's job grade from DnD (STAFF, TEAM LEADER, ...). It carries no access; it is used for document and learning-module targets (`documents.jabatan_id`, `learning_module_jabatan`), the approval line and exports. DnD sync and the user import only set jabatan and never touch roles. The migration `2026_12_13_110000_separate_jabatan_from_system_roles` converted the old one-role-per-user model and cannot be rolled back.

### Training flow
`Training` (`app/Models/Training.php`) is the core model. Participant steps are `PORTAL_STEPS` (pretest, session, attendance, evaluation, posttest), and their order is configurable per training. `TIMED_STEPS` (pretest, posttest, attendance, evaluation) all share one pattern: the trainer opens a step now or schedules it, with a closing time, a duration, or no limit, and can extend, retime or lock it. When you add or change a timed step, keep the trainer session controls, the trainer checklist and the participant portal consistent (see `TrainingJourneyTest`).

- Trainer side: `TrainingController` plus the nested `training/{training}/...` routes (questions, evaluation questions, toggles, resets, exports, Zoom off-cam scan).
- Participant side: `TrainingPortalController` under `training/portal/{token}`. It is **public**, authenticated by the token in the WhatsApp link, rate-limited (`portal` limiter), and the page polls `status` every 5s. Pretest reuses the quiz actions with `phase=pretest`.
- `app/Support/QuizRules.php` defines the quiz rules shared by video, document, learning-module and training quizzes: attempt limits, duration choices and what participants see after they finish. Evaluation form logic lives in `app/Support/TrainingEvaluationForm.php`.
- Attendance has one source per training (`trainings.attendance_source`): `manual` (participants fill the portal form, which the trainer opens like any timed step) or `meeting` (`Training::attendanceFromMeeting()`: no portal step; the trainer checks the name pairings on the meeting page and saves, see `MeetingAttendanceReport`). The create, edit and meeting pages share the attendance source selector. Matched participants default to present. Pairings come from, in order: what the trainer saved for that meeting, the name the trainer confirmed in the camera recap (`meeting_display_name`), then name similarity; one meeting name is proposed for one participant only. Attendance already saved from a meeting is shown as saved, and a new candidate for it is only a hint, because the form re-posts every row. Lateness, duration and camera data are informational only. Trainers may correct a pairing or status before saving. Preserve personal notes. While monitoring is running, the attendance card refreshes and saving is disabled. Kontrol Sesi, the roster notice and the meeting page each show the next step for the current state (nothing recorded yet, recorded but not saved, saved). When you change attendance, keep the forms, Kontrol Sesi, the participant portal, the camera recap and the recap export (`TrainingStepColumns`) consistent with the source (see `TrainingAttendancePolicyTest`).
- `php artisan training:simulate-dummy {training_id?}` fills a training with dummy participants for manual testing.

### Meeting platforms
Online trainings store `meeting_link` and `meeting_platform` (`zoom`, `google_meet`, `teams`, `other`); no link means face-to-face. Each platform is a `MeetingProvider` in `app/Support/Meetings`, registered in `MeetingProviders`: it recognises its own links and meeting codes, and optionally declares account credentials (`credentialFields`), live browser monitoring (`supportsMonitoring`), server-side attendance pull (`supportsAttendanceSync`, run by the `SyncMeetingAttendance` job) and chat import. Zoom is monitored live through its Meeting SDK; Google Meet (Meet REST API, service account with domain-wide delegation) and Teams (Graph attendance reports, app-only) are pulled after the meeting. Tests must fake those APIs. Keep tables, columns, routes and controllers platform-neutral (`meeting_accounts.provider` + encrypted `credentials`, `training_meeting_monitors`, `training_meeting_events`, `training_meeting_chat_messages`, routes under `training/{training}/meeting`); platform-specific code belongs in the provider class and its browser client (`resources/views/training/meeting-clients/<key>.blade.php`, `public/meeting-clients/<key>.js`). Users manage their own accounts at Akun Meeting (`MeetingAccountController`): one list page where add and edit open the shared side panel (`x-record-panel`). An account cannot be deleted while a training that is not yet closed still uses it (`MeetingAccount::activeTrainings()`, listed on the page); deleting it detaches closed and deleted trainings, turns their monitoring off and keeps their meeting records.

### Learning modules (one controller, three contexts)
`LearningModuleController` / `LearningModulePortalController` / `LearningModuleQuestionController` serve standalone modules (`learning-module`, `modul-saya`), video quizzes (`video/kuis/{module}`) and document quizzes (`document/kuis/{module}`). `EnsureLearningModuleContext` middleware keeps each module on its own context's URLs. Module items are polymorphic via a morph map (`video` / `document`) registered in `AppServiceProvider`. Modules have `formal` and `game` modes.

### Background work and memory limits
- Web requests are capped at **128MB** (`public/index.php`). Anything heavy (Excel import/export, AI, DnD sync) must go to a queued job in `app/Jobs`, not run in the request.
- `BackgroundTask` is the base for heavy imports/exports. It runs on the `heavy` queue on the AI connection, is unique per user and kind, and reports back through the `BackgroundTaskFinished` notification (in-app inbox, WhatsApp, email).
- `AiTask` is the base for AI jobs whose result the page polls. It creates a cache token (`newToken()`), the job writes its result to the cache, and the page polls an `ai-status/{token}` route. Payloads are encrypted.
- `config('queue.ai_connection')` resolves to `redis-long` in production (redis) and to the default connection locally or in tests. Horizon (`config/horizon.php`) runs `supervisor-1` (default, 128MB), `supervisor-ai` (ai, 256MB) and `supervisor-heavy` (heavy, 512MB). The `WorkerStarting` listener applies the supervisor memory as PHP `memory_limit`.

### External integrations
- **WhatsApp** (WAGHub): `WhatsAppService`, `Notifications/Channels/WhatsAppChannel`, `Support/WhatsAppNumber`. Used for OTP login, training invitations, reminders and task notifications.
- **AI (Gemini, OpenAI, Anthropic)**: admins pick the provider, API key (encrypted in `ai_settings`) and model per provider at Pengaturan AI (`AiSettingController`, gate `manage-ai-settings`); `GEMINI_API_KEY` / `GEMINI_MODEL` in `.env` are only the fallback. All calls go through `App\Support\Ai\AiClient` (provider classes in `app/Support/Ai`, registered in `AiProviders`). Material is built as Gemini-shaped parts (`text`, `inline_data`, `file_data`) and each provider translates them; only Gemini reads video. Check `AiSettings::isConfigured()`, never the config key. Users: `GeminiQuestionService` (generate and revise quiz questions from material), `DocumentBuilderAiService` (Dokumen Builder; for Job Description it reads the uploaded or requester jobdesk file, sorts the points into categories, then adds the standard points in code), `ZoomAttendanceAiService` (detect off-cam participants).
- **Helpdesk** (Permintaan Dokumen API `/api/helpdesk/v1`, `Api\HelpdeskController`): admins connect at Pengaturan Helpdesk (`HelpdeskSettingController`, gate `manage-helpdesk-settings`) by issuing a one-time connection code (`hd1_…`, holds the API URL and a fresh token; only its SHA-256 is stored in `integration_settings`, the shared key → value table for app-managed integration settings, keys prefixed `helpdesk.`). The helpdesk then registers its webhook URL and secret through `PUT /api/helpdesk/v1/webhook`. Issuing a new code keeps the previous token (and webhook) valid for `HelpdeskConnection::GRACE_HOURS` or until the helpdesk first calls with the new token. Always read these through `App\Support\HelpdeskConnection`; `HELPDESK_*` in `.env` are only the fallback while no code has been issued.
- **Guide videos per application**: this app stores the videos of every sibling application; `Application` (Master Data > Aplikasi, `/application`) lists those applications, and an admin ticks one or more of them on the video form (`application_video`). Each application has its own video order (`application_video.position`, set with Atur Urutan on its page; videos not placed yet come last), always read through `Application::orderedVideos()`. The application's `code` is the only link between both sides and never changes once saved; its name and domain can. An application connects in one of two ways, both public like the gallery:
  - a web application links to its own page, `/video?app=<code>` (the watch page keeps `?app=`; the page links back to `applications.url`);
  - an application that plays the videos itself reads `GET /api/videos?app=<code>` (`Api\AppVideoController`), which returns only what a guest may watch inside an app: uploaded files without an active quiz (`Video::playableInApp`). An unknown or inactive code gives an empty list, so a change here never becomes an error in an installed app. SAM App uses this with `sam-app` and `wms-app`; released versions read this response, so do not rename or remove its fields.

  Never name an application in code. To add or retire one, use the Aplikasi page (retire = Nonaktif; one with videos cannot be deleted).
- **DnD** (sibling HR app): `DndUserSyncService` / `SyncDndUsersCommand` sync employees nightly (`DND_SYNC_TIME`). A DnD role becomes the employee's jabatan, never an access role.
- Uploads go to `FILESYSTEM_DISK` (`public` or `s3`, never `local`). Build URLs through `Support/StorageUrl`.

### Scheduled commands (`routes/console.php`)
`training:send-reminders` (every 15 min), `dnd:sync-users` (daily), `horizon:snapshot`, `notifications:prune`. Horizon and `/log-viewer` are restricted to Super Admins.

### Conventions worth knowing
- `Model::preventLazyLoading()` is on outside production, and violations are logged rather than thrown. Eager-load relations.
- Excel import/export uses `maatwebsite/excel` with classes in `app/Exports` and `app/Imports`. Recap exports follow each training's step order and questions (`TrainingStepColumns`). The per-training recap (`TrainingRekapWorkbook`, button Ekspor Rekap) is read front to back: `Hasil Keseluruhan` (one compact row per participant, grouped by coordinator) followed by one detail sheet per step the training uses (`TrainingStepSheet` for attendance/pretest/posttest, `TrainingEvaluationSheet`). `TrainingRekapSummary` owns the coordinator grouping (derived from the approval line, `users.approval_id`) and each participant's list of shortfalls. Put new detail columns on a detail sheet, not on the front sheet. Tests read the workbook through `Tests\Support\ReadsTrainingRekap`. Sheets that write scores or counts implement `WithStrictNullComparison`; without it a score of 0 is left as a blank cell.
- Locale `id`, timezone `Asia/Jakarta`. Pint uses the `laravel` preset and excludes `lang/`.
