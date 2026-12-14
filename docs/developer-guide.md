# Developer guide: build a Bale bot

This guide takes a developer from a fresh copy of this repository to a deployed Bale bot. The project is deliberately small: PHP handles the webhook or cron run, MySQL holds durable work and state, and Bale provides the Bot API. There is no Composer install, Docker service, or long-running worker requirement.

## 1. Create a Bale bot

Create a bot with Bale's BotFather (`@botfather` in Bale) and keep the issued token private. Consult the [Bale Bot API documentation](https://docs.bale.ai/) when configuring the bot and before implementing a new API feature.

## 2. Prepare the project

1. Copy this boilerplate into a new project directory.
2. Create a dedicated MySQL database and database user.
3. Import `database/schema.sql` using phpMyAdmin, a hosting control panel, or MySQL CLI.
4. Ensure PHP 8.1 or newer provides `curl`, `json`, and `pdo_mysql`.
5. Configure `config.php`. Environment variables override its defaults. On shared hosting, filling in the defaults directly is supported; store the file outside the public web root whenever the host permits it.

Required configuration values:

| Setting | Purpose |
| --- | --- |
| `BALE_BOT_TOKEN` | Token supplied by Bale BotFather. |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Dedicated MySQL connection details. |
| `BALE_WEBHOOK_SECRET` | Long random value used in the webhook URL. |
| `WEBHOOK_DISPATCH_INLINE` | `false` queues updates for cron; `true` processes a small bot inside the webhook request. |

`platform` is intentionally fixed to `bale`. The API host is also validated as `https://tapi.bale.ai` so this code cannot silently be pointed at a Telegram-compatible but different platform.

## 3. Deploy and receive updates

Point the site document root to `public/`, making the endpoint:

```text
https://bot.example.com/webhook.php?secret=YOUR_URL_ENCODED_SECRET
```

Register that HTTPS URL using Bale's `setWebhook` API method. The secret is a query parameter because Bale's documented webhook method configures a URL. Do not add that complete URL to source control, logs, screenshots, or support tickets.

The normal shared-hosting configuration uses a quick webhook and a cron worker:

```text
* * * * * /path/to/php /path/to/project/cron/dispatch.php
```

Choose a schedule your host permits. `dispatch.php` claims a bounded group of persisted updates and may safely overlap with another cron invocation because claims use a MySQL lease. If cron is unavailable, set `WEBHOOK_DISPATCH_INLINE=true`; this is suitable for small, quick handlers only.

For polling development or hosts where a webhook cannot be exposed, delete the configured webhook in Bale, set `BALE_POLLING_ENABLED=true`, and schedule `cron/poll.php`. Do not use webhook delivery and polling at the same time.

## 4. Add bot behavior

Bot behavior lives in feature folders under `src/`. Each feature folder has a `main.php` file that returns a handler. The core loads these handlers during bootstrap, then checks them in folder-name order for every update. A handler returns `true` when it handles an update; returning `false` lets the next feature try it. This is update-trigger dispatch, not URL routing.

The portfolio demo lives in `src/genlead/main.php`; its Persian copy and channel/discount settings are in `config/genlead.fa.json`. It greets the user, requests a phone contact, asks for a name, checks channel membership, then sends the discount. The name and phone are stored in the MySQL `leads` table once the user provides their name; the row is updated with channel verification and the sent discount code after membership succeeds. Every incoming update is offered to feature handlers. A feature receives an `UpdateContext` with common message fields already extracted, plus shared `BotRuntime` services:

```php
use App\Bot\BotRuntime;
use App\Bot\UpdateContext;

return static function (UpdateContext $update, BotRuntime $runtime): bool {
    if ($update->type !== 'message' || $update->chatId === null || $update->command !== '/start') {
        return false;
    }

    // Bale usernames are optional. Fall back to the first name, then "there".
    $name = trim($update->username ?? '');
    if ($name === '') {
        $name = trim($update->firstName ?? '');
    }
    if ($name === '') {
        $name = 'there';
    }

    $runtime->bot->sendMessage($update->chatId, 'Hello ' . $name);
    return true;
};
```

`UpdateContext` also exposes `updateId`, `messageId`, `chatId`, `userId`, `username`, `firstName`, `text`, `caption`, `command`, `messageThreadId`, callback fields (including `inlineMessageId`), the typed update data, and the full raw payload. Optional Bale fields can be absent, so check for `null` before using them. If a feature claims a callback query by returning `true`, it should call `answerCallbackQuery()` itself; unhandled callback queries are acknowledged automatically.

To add a feature, create a directory such as `src/help/` and put its `main.php` entry point there. Return a callable with the same `(UpdateContext, BotRuntime): bool` signature. Use `UpdateContext` to match the update or command, and `$runtime->bot` to call Bale. Shared services such as `$runtime->states`, `$runtime->profiles`, and `$runtime->logger` are created once in bootstrap and reused. Keep feature helper classes in the same feature directory and match their namespace casing to the file path; the autoloader checks `core/` first, then `src/`. Do not put business behavior in `UpdateHandler.php` or Bale transport code in feature files.

## 5. Send messages, keyboards, media, and callbacks

`App\Bale\Bot` provides convenient methods for the common API calls:

```php
// Inside a feature handler, reply using the shared bot client and parsed context.
if ($update->chatId !== null && $update->messageId !== null) {
    $runtime->bot->reply($update->chatId, (int) $update->messageId, 'Received.');
}

// Send an inline keyboard. Bale's documented reply_markup fields are passed through.
if ($update->chatId !== null) {
    $runtime->bot->sendMessage($update->chatId, 'Choose:', [
        'reply_markup' => [
            'inline_keyboard' => [[
                ['text' => 'Confirm', 'callback_data' => 'confirm'],
            ]],
        ],
    ]);
}

// Answer a callback promptly.
if ($update->callbackQueryId !== null) {
    $runtime->bot->answerCallbackQuery($update->callbackQueryId, ['text' => 'Saved']);
}

// Reuse a Bale file ID or upload a local file.
if ($update->chatId !== null) {
    $runtime->bot->sendPhoto($update->chatId, $photoFileId);
    $runtime->bot->upload('sendPhoto', ['chat_id' => $update->chatId], 'photo', __DIR__ . '/../../private/banner.jpg');
}
```

Use `sendDocument`, `sendAudio`, `sendVideo`, `sendSticker`, `sendAnimation`, `sendVoice`, `sendLocation`, `editMessageText`, `editReplyMarkup`, `deleteMessage`, and `sendChatAction` in the same way. Use `getFile()` then `downloadFile()` only with a controlled destination outside the web root.

When Bale adds a method before this facade has a wrapper, use the generic method and then add a small typed wrapper once the application needs it repeatedly:

```php
$result = $runtime->bot->call('someBaleMethod', ['chat_id' => $update->chatId]);
```

## 6. Persist state safely

`StateRepository` keeps small JSON state records by a stable scope key. Use `updateAtomically()` when the new state depends on the old value:

```php
$runtime->states->updateAtomically('chat:' . $update->chatId, static function (array $state): array {
    $state['step'] = 'awaiting_phone';
    return $state;
});
```

The incoming update queue is the idempotency boundary: `updates.update_id` is unique, duplicate webhook deliveries are retained once, and only one worker claims an update lease. Handle outbound side effects so retrying an update is safe. Avoid sending an external message while a state transaction is open.

## 7. Validate before deployment

Run syntax checks from the project directory:

```text
php -l bootstrap.php
php -l public/webhook.php
php -l core/Bot/UpdateHandler.php
php -l core/Bot/UpdateContext.php
php -l core/Bot/BotRuntime.php
php -l core/Bot/Core.php
php -l src/core.php
php -l src/genlead/main.php
```

For a local smoke test, use a development database and token, run PHP's built-in server against `public/`, expose it through an HTTPS tunnel, register that tunnel as the Bale webhook, send `/start`, and inspect `storage/logs/app.log`. Do not commit test tokens, captured payloads, or production logs.

## 8. Production checklist

- Import the schema before registering the webhook.
- Expose only `public/`; prevent HTTP access to `config.php`, `src/`, `core/`, `database/`, and `storage/`.
- Use HTTPS and a separate token/database for each bot.
- Configure a cron job when inline dispatch is disabled.
- Monitor failed rows in `updates` and structured logs in `storage/logs/`.
- Keep database retention and user-data deletion policies appropriate for the bot.
- Read [`docs/agent/security.md`](agent/security.md) before adding uploads, admin features, payments, or integrations.

## 9. Tutorial: import the database schema

Importing the schema means asking MySQL to read `database/schema.sql` and create the empty tables that this bot needs. It does **not** import messages, users, or any other private data. Do this once for each new database, before you register the webhook or start the cron job. If you already imported an earlier version of the schema, import it again to create the new `leads` table; `CREATE TABLE IF NOT EXISTS` leaves existing tables and records intact.

First, create an empty database and a database user through your hosting provider or MySQL administrator. Record the database host, database name, user name, and password; they are the values for `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` in `config.php`.

### Example A: phpMyAdmin

1. Sign in to phpMyAdmin from your hosting control panel.
2. In the left sidebar, select the empty database you created for this bot. Do not select a database used by another application.
3. Select the **Import** tab.
4. Select **Choose File**, then choose this project's `database/schema.sql` file.
5. Leave the format set to **SQL** and select **Import** (or **Go**).
6. Wait for phpMyAdmin to show a success message.
7. Open the database in the sidebar and confirm that these tables exist: `users`, `chats`, `conversations`, `user_states`, `leads`, `updates`, and `event_logs`.

### Example B: MySQL command line

1. Open PowerShell or a terminal in the project directory.
2. Run the command below, replacing `BOT_DATABASE` and `BOT_USER` with your database name and user name:

   ```powershell
   mysql -u BOT_USER -p BOT_DATABASE < database/schema.sql
   ```

3. When prompted, enter the database user's password. The password is not shown while you type; this is normal.
4. If the command returns to the prompt without an error, verify the tables:

   ```powershell
   mysql -u BOT_USER -p -e "USE BOT_DATABASE; SHOW TABLES;"
   ```

5. Confirm the six table names listed in the phpMyAdmin example are displayed.

If MySQL is on another server or uses a non-default port, include its host with `-h`, and optionally its port with `-P`:

```powershell
mysql -h DB_HOST -P 3306 -u BOT_USER -p BOT_DATABASE < database/schema.sql
```

### Example C: hosting control-panel database importer

1. In the control panel, create an empty MySQL database, for example `account_bot`.
2. Create a MySQL user and assign it to that database with all privileges required by the bot (normally **ALL PRIVILEGES** for that database only).
3. Open the control panel's phpMyAdmin link or its database import tool.
4. Select the `account_bot` database, upload `database/schema.sql`, and start the import.
5. Check that the seven tables were created.
6. Put the exact database host, name, user, and password into `config.php` or the matching environment variables.

### If something goes wrong

- **Access denied:** check that the database user has been assigned to the selected database and that the password is correct.
- **Unknown database:** create the database first, then run the import again with its exact name.
- **MySQL version or JSON error:** this schema requires MySQL 8.0 or newer.
- **Tables already exist:** this is usually safe: the schema uses `CREATE TABLE IF NOT EXISTS`. It will not delete existing bot data, but it also will not update an existing table's structure.
