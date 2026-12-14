# Project Structure

```text
.
|-- .env.example                 Safe environment-variable template (not auto-loaded)
|-- .gitignore                   Excludes local secrets, logs, dependencies, and IDE files
|-- .htaccess                    Disables indexing and blocks private root files on Apache
|-- config.php                   Bale-only platform, API, webhook, queue, DB, and log config
|-- config/genlead.fa.json       Persian GenLead flow, copy, channel, and discount settings
|-- bootstrap.php                Runtime guard, autoloading, service wiring, generic errors
|-- core/                        Framework classes; keep bot-specific behavior in src/
|   |-- Bale/                    Bale API transport, facade, and typed update router
|   |-- Bot/                     Update context, runtime, dispatcher, and handler lifecycle
|   |-- Database/                PDO connection and repositories
|   `-- Support/                 Exceptions, logging, and text helpers
|-- docs/
|   |-- developer-guide.md       Setup, deployment, common API examples, operations
|   `-- agent/                   Vendor-neutral agent architecture and safety instructions
|       |-- security.md          Secrets, PII, deployment, and logging requirements
|       |-- structure.md         This file map and architecture overview
|       `-- features/
|           |-- bale-api-client.md       Transport and API contract rules
|           |-- messaging-and-media.md   Messaging, markup, files, stickers
|           |-- database-and-concurrency.md DB access, queue, and state rules
|           |-- logging-and-errors.md    Redaction, levels, and error handling
|           |-- routing-and-state.md     Update dispatch and scoped state
|           `-- extending-bale-api.md    Open-ended API extension guidance
|-- public/
|   `-- webhook.php              Validate and durably enqueue Bale POST updates
|-- cron/
|   |-- dispatch.php             Claim and handle pending webhook updates
|   `-- poll.php                 Optional getUpdates polling and queue dispatch
|-- database/
|   `-- schema.sql               MySQL/InnoDB tables, indexes, and utf8mb4 collation
|-- src/
|   |-- core.php                 Discovers feature main.php entry points at bootstrap
|   |-- genlead/
|   |   `-- main.php             English institute lead and channel-gated gift flow
|   `-- <new-feature>/
|       `-- main.php             Add one directory and entry point per new feature
|-- database/.htaccess           Denies HTTP access if repository root is document root
|-- storage/logs/.gitkeep        Private runtime log directory placeholder
`-- storage/.htaccess            Denies HTTP access if repository root is document root
```

Framework classes use the `App\\` namespace and map to `core/`; the autoloader then checks `src/` for feature helper classes. Keep `src/` focused on `core.php` and feature directories. The webhook validates and stores an update under the unique `update_id`, then acknowledges quickly by default. A cron dispatcher atomically claims pending records with an expiring lease; after a crash, a later run can reclaim them. `WEBHOOK_DISPATCH_INLINE=true` opts into synchronous handling for hosts without cron. Polling and webhook modes are mutually exclusive.

Each immediate feature directory under `src/` can provide a `main.php` that returns a `(UpdateContext, BotRuntime): bool` callable. `src/core.php` discovers and loads these entry points during bootstrap; `Core` offers each update to them in sorted directory order until one returns `true`. Return `false` when a feature does not match the update. `UpdateHandler` creates one `UpdateContext` for each update and keeps logging, profile persistence, fallback callback acknowledgements, and state bookkeeping outside feature code. A feature that claims a callback query must answer it itself.

MySQL coordinates requests; process memory is not used for correctness. State updates lock only the affected `scope_key` row and commit before outbound HTTP calls. Outbound request spacing is local to each PHP process, so keep simultaneous dispatcher processes within Bale's bot-wide quota. Set `public/` as document root and prevent HTTP access to configuration, source, schema, and logs.
