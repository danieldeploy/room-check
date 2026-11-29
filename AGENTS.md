# Management Hub — instructions for future development

This repository powers `check.welcomehostel.pt`. The production branch is
`agent/room-item-assignments`; `main` is not the deployment branch. Read
`docs/AUTOMATED_DEPLOYMENT.md` before changing release behavior.

## Scope and decisions

- For each requested change, establish five points in a short specification:
  expected behavior; users and permissions; inputs and affected data; failure
  handling; acceptance checks. Infer answers from the request and existing
  project decisions. Ask the owner only when a genuinely missing decision
  changes the outcome; do not request routine technical approvals.
- Preserve existing modules and the application's transversal conventions for
  roles, bilingual content, shared form behavior, and sensitive data.
- For invoice collection, group by invoice **issue date** in the selected
  calendar month, irrespective of service period. For an enabled monthly schedule,
  run on the account's chosen day and time in `Europe/Lisbon` during the following
  month, collecting invoices **issued in the previous calendar month**. Preserve
  one scheduled request per account, property, and run month, including across
  daylight-saving and year changes. Do not substitute the service month for the
  issue month: an August service invoice issued in September belongs to the
  September issue-month collection, normally scheduled in October. Preserve
  the existing Airbnb export-month exception unless the owner requests a change.
- Reuse credentials configured in the encrypted Management Hub vault and the
  established 2FA channel. Do not ask the owner to enter portal passwords in
  chat, add credentials to URLs, or log in through a browser for each run.
- Use one transversal portal-map diagnostic for Booking and future portals. Record
  only structural selector hints and allowlisted URL components in private storage;
  never capture field values, OTPs, cookies, response bodies, invoice contents or
  raw URL query tokens. Diagnostic output is always an unvalidated draft. A map
  becomes valid only after authenticated login, property/account checks, date
  extraction, pagination and document retrieval have been tested on that portal.
  Keep each portal's selectors and exceptions separate within the common workflow.

- Owner instruction, 2026-10-04: retain the Management Hub TOConline test button
  throughout diagnosis. Do not remove or automatically expire it before the real
  end-to-end automation has been verified and the owner explicitly asks for its
  withdrawal. Keep manual confirmation, repeat protection and private test history.

## Automation exception alerts (permanent owner rule)

- Owner instruction, 2026-11-07: every existing and future project automation
  must report detected unexpected exceptions, execution errors and blocked or
  unverified completion through WhatsApp to the already configured manager.
  This applies across modules and execution hosts, not only invoice collection.
- Record each incident durably; deduplicate repeat observations/retries of the
  same incident. Preserve explicitly approved retry windows and escalation
  thresholds; do not silently discard a final failure or required human action.
- Identify the automation, affected account/property when relevant, time in
  Europe/Lisbon, safe problem summary and required action. Never include
  credentials, OTPs, raw logs or private document contents.
- Reuse the existing WhatsApp client and approved recipient. Template reuse
  requires matching its fixed wording, language and parameter contract.
  The server-specific `whm_storage_alert_v1` is not a universal automation alert.
- See [ADR-005](docs/decisions/ADR-005-automation-exception-alerts.md).
  Recording this rule does not prove universal implementation or delivery.

## Browser tabs opened by automations (permanent owner rule)

- Applies to **every existing and future browser automation**, whether Booking,
  Meta/Facebook, Cloudbeds, email or another portal. The automation that creates
  a Chrome tab must explicitly **register ownership of that tab/page ID** and
  release it in its normal completion/finally path. New browser workflows must
  include tests for owned-tab cleanup; never rely on the owner repeating this rule.
- Close only task-created temporary tabs as soon as their task is finished and
  it is safe to do so. Never close a tab opened manually, a pre-existing/reused
  page, or a page required continuously by another task. Preserve human
  verification/CAPTCHA steps, active operations and unsaved form/message drafts.
  On uncertain ownership or page state, leave the tab open.
- Keep the persistent Chrome process/profile, cookies, authenticated sessions,
  Management Hub access and Booking login continuation intact. Closing a tab is
  not permission to log out, clear browser data, terminate Chrome, or delete a
  persistent profile.
- Implement tab ownership within the **existing Windows AccesControl agent/task**
  (e.g. `createControlledTabOwnership` for the invoice runner); other automation
  entrypoints must adopt the same contract. **Do not create a new watchdog,
  permanent service, cron or five-minute global tab scan.** No task = no tab
  cleanup work. A short delay is permitted only for a specific pending tab,
  never as an always-on poller.
- The same ownership rule applies to File Explorer windows created by an
  automation on AccesControl: register the exact HWND when opening and close
  only that window after verified task completion. Never terminate
  `explorer.exe` or close windows opened manually, reused by the owner,
  in use, or of uncertain origin.
- A reusable **nonresident** helper is installed locally at
  `%LOCALAPPDATA%\\ChatGPTAutomation\\ManagedUI\\managed-ui.mjs` (read
  `README.md` in that folder). Ad-hoc ChatGPT/Remote Desktop Commander
  automations may use `begin`, `open-tab`/`open-explorer`, and `finish`
  to keep exact task ownership. Existing code that already tracks its own
  tabs, such as the invoice runner, must keep its verified cleanup.
  Never assume the helper automatically intercepts every ChatGPT tool,
  browser, chat, or manually opened window; unsupported tools must use
  their own cleanup when possible or report the limit.
- Acceptance for any new browser automation: explicitly track each created tab,
  safely close it after completion (including error cleanup when confirmed safe),
  retain reused/manual tabs and all sessions, preserve human intervention and
  drafts, and confirm the agent's next task still works.

## ZKAccess configuration completeness

- Owner instruction, 2026-11-11: future access-control configuration must preserve
  the native validation/save/dependency-notification lifecycle and verify a new
  real event after relevant metadata changes. A correct database name alone is
  not completion. Use stable door identities, preserve credentials/permissions
  and historical events, and report per-door acceptance honestly.
- Read `docs/ZKACCESS_CONFIGURATION.md` before implementing or repairing ZKAccess
  configuration. It records the inspected vendor callback/refresh mechanism,
  the successfully verified door-name repair and its limits. Do not generalize
  the repair to a different software version without inspecting its behavior.

## Project memory and orientation

- Before changing a module, read `docs/PROJECT_MEMORY.md`, then
  `docs/PROJECT_STATE.md`, the relevant document under `docs/flows/`, and any
  applicable ADR under `docs/decisions/`. Then verify the current code/tests
  and check open PRs for in-flight work not yet present on the production branch.
- Treat the repository as the durable technical source of truth; chat history is
  context, not authoritative project state.
- In the same PR, update `docs/PROJECT_STATE.md` when a relevant change alters
  feature state, external dependencies, production workflows, blockers or
  acceptance status. Update the relevant flow when inputs, transitions,
  retries, permissions, failure behavior or acceptance checks change.
- Create or supersede an ADR only for a durable decision that future work must
  preserve. Do not create ADRs for routine refactors or formatting.
- Keep `docs/project-memory.json` aligned with new architecture-sensitive
  modules. The CI project-memory guard intentionally ignores test-only and
  visual/static-only changes, but mapped runtime domains must update their
  required documentation.
- Never place credentials, PINs, OTPs, guest personal data, private invoice
  contents or other secrets in project-memory documentation.

## Engineering skill orchestration

- Repository rules, durable project decisions, owner instructions, and current
  code/tests override any global or personal ChatGPT skill. Skills guide the
  development process; they are not a second source of product truth.
- For routine changes with clear requirements, do not invoke a full
  brainstorming/design-approval workflow merely because Superpowers is
  available. Establish the requested rule and scope from the repository and
  continue under the standing authorization.
- For bugs, failing tests, unexpected behavior, performance regressions or
  integration failures, use systematic root-cause debugging before proposing a
  fix. For meaningful logic changes, use the existing practical test seam and
  regression/TDD discipline when appropriate. Do not introduce a new test
  framework solely for a trivial visual, static or configuration-only change.
  Use fresh verification evidence before claiming a change is complete.
- Owner decision, 2026-11-28: use Ponytail as the default coding criterion
  for future tasks. Make the smallest complete change, reuse existing code and
  avoid needless abstractions or dependencies. Keep scope analysis, real-risk
  tests, security, permissions, accessibility and mandatory PR/deploy checks.
  Project rules and explicit owner decisions always prevail.
- Use Grill Me **light** only after repository/code/tool investigation leaves a
  genuinely unresolved decision that changes architecture, persistent data,
  permissions/security, an external contract, irreversible behavior or scope.
  Ask at most three material questions and then resume the already-authorized
  work. Full Grill Me is only for an explicit owner request.
- Do not automatically request a Codex second opinion, independent reviewer or
  extra approval checkpoint merely because such a mechanism exists. Use one
  only when the owner explicitly requests it or a repository policy requires it.
- Limited Graphify trial: for repository coding tasks, prepare Graphify
  in an isolated development environment when available (for example,
  `uv tool install 'graphifyy[sql]'`), then generate a local code-only graph
  without an LLM backend. Use scoped graph queries for dependency, caller and
  impact questions; verify relevant findings against current code/tests and
  repository documents. If installation or indexing is unavailable, stale or
  incomplete, continue direct source inspection and report the limit. Never
  make Graphify a release dependency or run its indexer on production or
  AccesControl. Do not enable external semantic backends or upload private
  code/data for this trial.
- For production automations and external integrations, apply the
  observability-and-instrumentation criterion selectively: identify the
  operational question, then retain only safe correlation IDs, outcomes and
  error categories needed to answer it. Reuse existing incident/WhatsApp
  mechanisms; never log secrets or sensitive document contents.
- After each actual use of Ponytail, Graphify or the observability criterion,
  report briefly which one was used, the specific finding or avoided work,
  and whether it helped (or why it did not). Continue this feedback until
  the owner asks to stop. Do not claim a tool was used when unavailable.

## Skill availability notices (permanent owner rule)

- Owner instruction, 2026-11-29: at the start of development work and after an
  environment change, verify that the agreed Ponytail, Graphify and
  observability guidance is available. Check runtime prerequisites when
  applicable; an installed skill is not proof of a working tool. For Graphify,
  verify the available query mechanism and a graph matching the current source.
- If an expected skill or prerequisite is missing, disabled, failing or stale,
  notify the owner promptly in the current chat: identify what is unavailable,
  the confirmed cause (or that it is unknown), its impact and the fallback.
  Never silently stop using it or claim that source-only work used Graphify.
- Try recovery through existing authorized methods without asking the owner
  to repeat setup. Preserve permission boundaries and the limited Graphify
  scope; this rule grants no new access or permission to bypass restrictions.
- While unresolved, repeat the short notice in each affected development task,
  including after a new chat or machine change. Report recovery only after
  verifying it. Keep this warning policy until the owner explicitly changes it;
  stopping routine usefulness feedback does not silently stop failure notices.
- Distinguish unavailable from not applicable to the task. These checks happen
  during active work; do not imply continuous background monitoring or advance
  warning of infrastructure changes that have not been observed.

## Management Hub session recovery

- Standing owner authorization, 2026-11-17: consult all Management Hub modules,
  historical records/activity and data/activity created from this date onward,
  until the owner explicitly revokes this permission. This includes read-only
  investigation of processing runs, errors, retries and delivery/confirmation
  states. Reuse available authorized access without requesting renewed consent
  for routine consultations or a new chat. See
  `docs/decisions/ADR-006-standing-hub-read-authorization.md`.
- Owner consent and technical access are separate: verify the connected identity,
  actual tools, scopes and session validity. Missing functionality is not missing
  owner permission; never claim an unavailable record was checked. This standing
  read permission does not itself authorize writes, retries, sends, deletions or
  access-scope expansion. Existing action-specific authorizations and secret
  protections remain in force.

- Owner instruction, 2026-10-20: use the direct Hub OAuth/MCP connection for its
  supported operations once the owner has activated it in ChatGPT; do not require
  installing ChatGPT on the Windows PC. See `docs/HUB_CONNECTOR.md`. Verify the
  connected identity with `hub_get_profile` and respect its granted scopes. An
  installed endpoint is not proof of an activated connection. The connector's
  renewal/revocation belongs to the platform OAuth flow; never print, export or
  manually copy its tokens. It does not create a browser session or replace a
  visual UI acceptance check. Keep using the existing secure browser recovery
  order below for browser-only tasks.

- Owner instruction, 2026-10-05: an expired Management Hub session during an authorized task is recoverable. Retry sign-in through the project's existing secure access method and continue the task; do not stop or ask the owner to repeat routine login while approved reusable access is available.
- Never request, expose, or commit passwords, one-time codes, or tokens. If the secure method is unavailable or invalid, try the other already-authorized project control path for the task, then report the specific blocker. For a visual UI acceptance check, restore the signed-in page and observe the live update without refreshing; an API task result alone is not proof of visual behavior.

- Owner instruction, reaffirmed 2026-10-15: opening and operating the Management Hub for the authorized project task is already authorized. Do not ask again merely because a new chat or browser session has started.
- Recovery order: reuse the existing authenticated administration tab/profile first; use the supported secure saved-credential mechanism if available; then use an existing authorized API or paired-agent control only for operations within its actual scope. Do not log out, clear cookies, replace profiles, or inspect/export saved passwords or session tokens to recover access.
- Historical access used an existing signed-in Hub session or the secure login flow. An administration Chrome profile was reported as persistent and separate from the Booking automation profile; verify its availability in the current environment rather than assuming profiles or saved credentials are shared with Cloud Browser. Owner permission to retain access is not proof that reusable credentials were configured.
- The paired Windows agent's delegated test control and the protected WHM deployment API are not administrative browser sessions. Never expand their scope or use them to evade a browser protection or approval denial.
- If user input is genuinely necessary, identify the exact service/account and present its secure login in the same turn; do not end with an offer that requires another request. Respect a declined login and platform recovery limits. Continue independent authorized work, and state the exact remaining blocker. After successful authentication, continue the original task immediately rather than ending at login confirmation.

## Changes and review

- Work on a separate branch and open a PR targeting
  `agent/room-item-assignments`. Avoid direct pushes and force pushes to that
  branch. Keep changes scoped and add tests for meaningful behavior or risks.
- Required PR checks are `validate` and `windows-agent`, provided by GitHub
  Actions. Merge only after both pass against the current branch. The `deploy`
  job runs after merge and must not be required on PRs.
- Never put passwords, 2FA codes, tokens, or production invoice contents in
  source, fixtures, logs, or PR descriptions. Keep deployment secrets in the
  protected `management-hub-production` environment.

## Release and verification

- Standing owner authorization, reaffirmed on 2026-10-01: for requested work
  in this Management Hub project, merge reviewed PRs after `validate` and
  `windows-agent` pass, publish through the guarded automatic deployment, and
  perform the necessary production acceptance checks without asking again for
  routine merge or deployment permission. The owner also authorizes controlled
  WhatsApp alert tests to their existing configured recipient when necessary
  to verify the requested workflow. This authorization remains in effect until
  revoked; it does not authorize unrelated work, new recipients, or bypassing
  platform approval review, required checks, or deployment safeguards.
- Source publication authorization, reaffirmed on 2026-10-02: the owner authorizes
  publishing scoped source, test, and documentation changes for requested
  Management Hub work to `danieldeploy/room-check`, currently a public repository,
  without asking for routine publication approval for each change. This remains
  valid until revoked. It does not authorize publishing credentials, private
  invoices, unrelated data, or bypassing platform approval review.
- When the request authorizes a change, complete implementation, CI, PR merge,
  and the automatic production deployment without asking for repeated cPanel
  login or permission at each routine step. `HUB_DEPLOY_ENABLED=true` may stay
  enabled. The deployment environment must allow only the production branch.
- Respect the guarded WHM deployment, backup gate, exact commit checks, and
  serialized deployment in `docs/AUTOMATED_DEPLOYMENT.md`. Do not bypass them
  with an arbitrary upload or an unreviewed server edit.
- After deployment, verify the installed commit and the affected behavior in
  production. For automated portal workflows, verify the relevant complete
  cycle when access is available. Report separately: integrated, deployed,
  and functionally verified. Never claim an authenticated workflow was tested
  based only on the public login health check.
- If a deployment fails or its outcome is uncertain, inspect server state
  read-only before any retry. Do not repeat a mutation blindly. Diagnose,
  repair, rerun appropriate checks, then publish and verify. Prefer a reviewed
  revert for compatible code; data restoration needs separate verification.
- Report what changed, tests run, production commit, functional result, and
  concrete unresolved limitations. Ask the owner only for a genuinely new
  product decision, access that cannot be recovered from existing secure
  configuration, or an unapproved external action.

