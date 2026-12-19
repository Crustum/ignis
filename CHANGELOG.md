# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.3.0]

### Added

- `get-absolute-url` accepts named-route `parameters`; values the route template does not consume become query string parameters
- Project rules grouped in sub-folders of `.ai/rules` are indexed; `record-rule` appends to the matching nested file (preferring a top-level file on ties) and unreadable sub-folders are skipped
- `read-log-entries` makes the channel optional, defaulting to the `error` channel; explicit unknown or non-file channels still error with the configured-channel list
- Remote skill audit client skips SSL verification only for local `.test` endpoints
- `database-query` returns binary values as `0x`-prefixed hex so binary columns survive JSON encoding
- Custom skills with missing or invalid frontmatter are kept instead of dropped: existing agent registrations stay untouched, user overrides are preserved, and failures are reported on update
- Full Inertia.js support for CakePHP applications: pages render by view convention or explicitly from controllers, with shared props, deferred/optional/scroll/live props, Precognition validation, flash toasts, SSR management commands, and adapter testing helpers
- InertiaUI starter guidance: scaffold a Vue (default) or React frontend runtime, and bake Inertia controllers and pages with DTO type-hints and server-built pagination
- React and Vue Inertia development skills: page components, client-side navigation with prefetching, form handling, deferred props, polling, and infinite scroll
- Inertia guidance is scoped to projects that actually use Inertia, so non-Inertia applications receive no Inertia instructions
- Viator guidance: typed route, form, entity, enum, Inertia, broadcast, and environment contracts generated from CakePHP sources stay available to frontend code without hand-maintained URLs

### Changed

- Flag-mode partial updates keep the skills section from the stored config, so later `ignis update --guidelines` runs no longer lose the skills activation guidance
- Test guidance is gated by project shape: bake-test and feature-test advice appears only with a `tests/TestCase` layout, and factory-helper advice only when `dereuromark/cakephp-fixture-factories` is installed
- Tool execution output substitutes invalid UTF-8 with the replacement character instead of failing the whole run
- Skill packs shipped with Ignis itself are discovered in isolated/cpx runs against projects that do not have Ignis installed
- Log tools honor an optional host-registered channel-to-file map for channels whose engine does not write files directly; omitted channels default to the error channel's file or the first configured file log channel, and refusals list the configured file channels

## [1.2.0]

### Added

- `ignis install --isolated`: write agent MCP entries using the isolated `bin/ignis` entrypoint with `--project` (interactive prompt when MCP is selected, persisted as `mcp_isolated` in `ignis.json`)
- Isolated mode: `bin/ignis` standalone entrypoint bootstrapping any CakePHP project via `--project`, with transparent `ignis` command prefix handling, local autoload priority, and unbuffered output for piped runs
- `--project` option across MCP and install commands (`mcp`, `execute-tool`, `list-tools`, `list-skills`, `inspector`, `install`, `update`, `add-skill`, `index-rules`) targeting configuration, database, routes, logs, and write paths at an external project root
- `Support\PharMode`: isolated-execution detection (`Phar::running()`, `IGNIS_PHAR` / `IGNIS_ISOLATED`) with `--project` / `IGNIS_PROJECT` resolution
- `ToolExecutor` isolated subprocess callback into the PHAR entrypoint (`execute-tool --project=...`) instead of the host `bin/cake.php`, so hosts without Ignis installed can serve tools
- Inspector isolated mode spawning `bin/ignis mcp --project=...` instead of host `bin/cake.php mcp start` for hosts without `crustum/mcp`
- `ContainerInvoker` self-registration when the host does not load `crustum/mcp`, keeping `tools/list` and tool calls working in isolated runs
- Late third-party tool registration: `ignis execute-tool` resolves `Ignis.mcp.tools.include` classes from the container on demand (e.g. tools appended by plugin bootstraps after container build, like `MongoPlugin::registerMcpTools()`)
- `box.json.dist` for standalone PHAR builds; `composer.json` `bin` entry for `bin/ignis`
- Docs: isolated mode (cpx / PHAR) section with third-party tool recipe
- `app-info` tool: CakePHP/PHP versions and notable installed packages from the project lock file
- `list-routes` and `describe-route` tools backed by the `Support\RouteMap` (booted-router resolution with handler, methods, middleware, and bindings)
- `describe-tables` tool backed by the `Support\AppMap` (ORM table map: live columns, patchable fields, associations, finders, behaviors)
- Route middleware accuracy: `Support\RouteMap` reads the booted host application captured at plugin bootstrap (`Support\BootedApplication`) instead of a fresh instance, so plugin-provided middleware is reported

### Changed

- `ExecuteToolCommand` container typehint narrowed from PSR to `Cake\Core\ContainerInterface`
- `RulesIndexCommand` uses the shared console trait (`--project` / `--no-interaction` options)

## [1.1.0]

### Added

- `ignis list-tools` command listing available MCP tools (`list` output or `--format json`), with tests
- Standalone `Manifest\IgnisManifest` provider: plugin manifest without `ManifestInterface` on the plugin class, so Ignis loads and runs without `crustum/plugin-manifest` installed

### Changed

- `record-rule` scope narrowing: exact-glob filing only, legacy multi-glob files untouched, index wording "check every row for a glob matching the file's path and read every matching rule file"
- Log entry splitting keeps timestamps inside messages: `getEntrySplitRegex()` anchored (`^` + `m`)
- Frontend Bundling guideline suggests `composer run dev` only when a `dev` script exists: `Composer::hasScript()` + `GuidelineAssist::hasComposerScript()`
- LF line endings for config files: `TomlFileWriter` `lineEnding` detection (LF for new files), `Config::set()` writes `"\n"`
- Testing/coding skill prose: unit-vs-feature base class, `setUp()` global-fake exception, sentence-case headings, `RecordRule` glob description ("Rules with the same glob share a file")
- Remote skill downloads preserve exec bits on `100755` tree entries (non-Windows)
- Guideline Twig escape extraction: `@{{ }}`, `@{% %}`, `@@` extracted before rendering, bounded at blank lines/fences, `verbatim` skipped
- `FileWriter::isPlainJson()` tries `json_decode` first; JSON5-feature pre-check dropped
- `TomlFileWriter` tolerates leading spaces/tabs; `removeExistingServer()` refactored to stop at header lines only
- Remote skill URLs per-segment `rawurlencode` via shared `encodePath()`; `normalizeUrl()` decodes `%XX` path + branch, `+` kept literal
- `Fences::PATTERN` accepts `\r` before the closing fence line (CRLF code blocks)
- `last-error` matched by entry level: `ERROR_LEVELS`, level-capturing `getEntryLevelRegex()`, widened bracket timestamps (fraction + `T` + zone), JSON numeric `>= 400` or named levels
- Docs: Gemini CLI tab removed, rules-index example + exact-glob filing wording, `bin/cake ignis index-rules` paragraph

### Removed

- `Mcp\Tools\ApplicationInfo`: resource builds the payload directly from `ProjectManager`; docs mark Application Info as a resource

## [1.0.0]

### Added

- Plugin install-path support (`Install\InstallPath`, `ProjectRoot`): `ignis install` / `update` sync project `.ai` assets for the plugin path
- Clickable console file links (`Support\FileLink`)
- `Ignis.guidelines.exclude` config key to skip guideline keys shown in the install summary
- MCP configuration support for Antigravity and Pi agents (`.pi/mcp.json` default via `Ignis.agents.pi.mcp_config_path`)
- `ignis index-rules` command regenerating `.ai/rules/index.md` with conflict detection and skipped-file warnings, plus `RuleRepository::exists()/conflictedFiles()/unindexedFiles()`
- `NullSchemaDriver::getTables()` listing tables through the Cake schema collection with empty-list fallback
- `ClaudeCode::guidelinesPath()` keeps `CLAUDE.md` for existing projects unless explicitly configured
- OpenCode `.opencode` directory detection and container registration via event
- Third-party NPM package guidelines and skills (`PackageRegistry::composerNameFromSkillPackFolder()`, fluent `ThirdPartyPackage` discovery)
- `testing-best-practices` skill (assertions, endpoint tests, isolation, naming, performance, review, security, test-data) and `cakephp-best-practices` refresh (routing, validation, caching, collections, config, mail, migrations, query-builder)
- Skill parse-failure reporting (`Support\SkillParseFailures`, `ReportsSkillParseFailuresTrait`): broken/unclosed/missing frontmatter is reported during `install` / `update` / skill sync instead of failing silently
- Fenced-code safety for composed guidelines (`Support\Fences`, `MarkdownFormatter`): nested/tilde/indented fences and backend/frontend `api.twig` nesting fixtures
- `database-connections` lists per-connection engine types (explicit `engine` key wins, Cake core drivers keep canonical names, others derive from driver short name; default resolves via `ConnectionManager` aliases)
- DB schema tooling: check-constraint fallback, MySQL driver fixes, `ApplicationInfo` driver engine name
- Browser-logs cluster: route gating, channel log path, truncated fragments, watcher serialization
- `Rules` glob areas and `RuleRepository` skill preservation
- `record-rule` defaults to enabled with description pointing at the shared `.ai/rules` notes
- Slimmed always-loaded guidelines (`foundation.twig`, `php/8.4`–`8.5/core.twig`, `infer-conventions` checklist with `grep --` hints, corrected testing assertions guidance)

### Changed

- Agents are sorted alphabetically in `IgnisManager`
- Vendor guidelines that fail to render are skipped with bundled fallback (`Support\RenderFailures`)
- MCP config writers rewritten for robustness (`Install\Mcp\FileWriter`, `TomlFileWriter`); JSON5 writer rejects non-object configuration roots
- Agent detection paths and config keys refreshed (Antigravity, Claude Code, Junie)
- `UpdateCommand` reordered for silent MCP-only updates; package discovery prompt is skipped when run via composer script
- `DatabaseQuery` hardened: state-machine read-only parser, literal-safe prefixes, CTE case-insensitivity
- `GitHubSkillProvider` / `GitHubRepository`: UTF-8-safe rules, SSH remote validation, Blade and PHP files rejected from remote skills, `SKILL.md` preserved on rejected download
- `Config` handling rejects non-object roots; blank executable paths treated as unset; browser log channel registered from plugin
- `browser_logs_watcher` is disabled by default (`config/ignis.php`)
- Test suite migrated from Mockery to `jasonmccreary/double` (`VerifiesDoubles`)

### Fixed

- Read-only bypass in `DatabaseQuery` via state-machine parser
- Signaled-process crash when detecting test enforcement in `InstallCommand`
- Missing project rules directory no longer breaks the `ignis` guideline render

## Prerelease

Initial release of `crustum/ignis` (`Crustum\Ignis`).

CakePHP 5 plugin for AI-assisted development: guidelines, agent skills, MCP tooling, and install/update commands. See `docs/index.md`.

### Added

- `bin/cake ignis install` / `update` — discover and sync MCP, guidelines, and skills for installed packages
- Agent adapters (Cursor, Claude Code, Codex, Gemini CLI, Copilot, Junie, and related) with MCP registration helpers
- Composable AI guidelines (Twig text compile) for CakePHP, PHP, Pest, MCP, and ecosystem packages
- Versioned guidelines (package major / PHP minor trees) and path-scoped `@scoped` rules → `.ai/rules/ignis`
- Agent skills from Ignis core, installed plugins (`resources/ignis`), and multi-target skill packs
- Skill pack discovery (`SkillPackDiscovery`) via Composer `installed.json` (transitive packs; provider ≠ target)
- Major-version gating for pack skills/guidelines (`resources/ignis/pack/{vendor}/{package}/{major}/…`)
- MCP server (`cake-ignis`) tools for application inspection on `crustum/mcp`
- Package detection via `crustum/inspector`
- Commands: install, update, add-skill, list-skills, MCP helpers, and related console UX
- Config: `config/ignis.php`
- Public docs: `docs/index.md`, `docs/Versions.md`

### Dependencies

- `crustum/mcp`, `crustum/inspector`, CakePHP 5, Symfony Finder/Filesystem/Yaml, Twig
- Optional companion packs (e.g. `crustum/cakephp-skills`) are discoverable when installed
