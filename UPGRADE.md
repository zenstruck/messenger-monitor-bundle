# Upgrade Guide

## 0.9.0

* SMTP debug is no longer stored in new email handler results by default. Set
  `storage.email.store_smtp_debug: true` to retain it. The `Bcc` header is no longer stored
  in email headers. Existing history entries are unchanged until purged.
* The UI now serves its CSS and JavaScript from the bundle. Run `php bin/console assets:install public` after updating. If you overrode `styles.css.twig`, move your changes into your own stylesheet and include it through the layout's `stylesheets` block.
* The default layout no longer loads htmx. Include it in your own assets if your template overrides use it.

## 0.8.0

* `ProcessedMessage` has three new nullable string columns: `message_id`, `correlation_id`, and
  `causation_id`, with non-unique indexes on `message_id` and `correlation_id`. Generate and run
  a Doctrine migration before restarting workers. Existing history rows keep null identities.
  Custom history storage must implement `Storage::flow(string $correlationId): Flow` to provide the flow list on message details.
* UI actions for removing or retrying messages and triggering tasks now require Symfony's CSRF protection.
  Install `symfony/security-csrf` and enable `framework.csrf_protection` in your app. Enable sessions for
  stateful protection, or configure stateless action IDs on Symfony 7.2+ as shown in the README.
* CSRF token IDs are now `zenstruck_messenger_monitor_remove`, `zenstruck_messenger_monitor_retry`,
  and `zenstruck_messenger_monitor_trigger`. Overridden templates should call `helper.generateCsrfToken()`
  with only the action (`remove`, `retry`, or `trigger`). Reload open pages before submitting actions.
* `ProcessedMessage` has a new nullable JSON `input` column. Generate and run a Doctrine migration
  before restarting your Messenger workers.
* `Storage::metrics()` replaces `Storage::averageWaitTime()` and `Storage::averageHandlingTime()`.
  Custom storage implementations must return both status counts and both average durations in milliseconds.
  Apply the specification's status filter to the averages and return zero when no attempts match.
* Replace `$storage->count($specification)` with `$storage->filter($specification)->count()`.

## 0.7.0

* `ProcessedMessage::$description` changed from Doctrine `string` (`VARCHAR(255)`) to `text`.
  Generate and run a Doctrine migration before restarting your Messenger workers.
  If you override the field mapping in your entity, remove the override or change its type to `text`.

## 0.6.0

* `ProcessedMessage::$memoryUsage` Doctrine type changed from `int` to `bigint`.
  A migration will be needed to update your database schema.

## 0.5.0

* If custom code accesses `ViewHelper::$storage` directly, call `ViewHelper::storage()` instead.
  The method throws a `\LogicException` when history storage is disabled.
* The Live Components were removed. If you enabled them in your config,
  you will need to remove the `zenstruck_messenger_monitor.live_components`
  entry.
* Two new `bigint` columns were added to the `processed_messages` table:
  `wait_time` and `handle_time`. These are milliseconds. You will need to
  create a migration to add these columns to your database. They are not
  nullable so your migration will need to account for existing data. You
  can either truncate (purge) the `processed_messages` table or have your
  migration calculate these values based on the existing data.

  Here's a calculation example for MySQL:

  ```php
  use Doctrine\DBAL\Schema\Schema;
  use Doctrine\Migrations\AbstractMigration;

  final class VersionXXX extends AbstractMigration
  {
      public function getDescription(): string
      {
          return 'Add processed_messages.wait_time and handle_time columns';
      }

      public function up(Schema $schema): void
      {
          // Add the columns as nullable
          $this->addSql('ALTER TABLE processed_messages ADD wait_time BIGINT DEFAULT NULL, ADD handle_time BIGINT DEFAULT NULL');

          // set the times from existing data
          $this->addSql('UPDATE processed_messages SET wait_time = TIMESTAMPDIFF(SECOND, dispatched_at, received_at) * 1000, handle_time = TIMESTAMPDIFF(SECOND, received_at, finished_at) * 1000');

          // Make the columns not nullable
          $this->addSql('ALTER TABLE processed_messages CHANGE wait_time wait_time BIGINT NOT NULL, CHANGE handle_time handle_time BIGINT NOT NULL');
      }

      public function down(Schema $schema): void
      {
          $this->addSql('ALTER TABLE processed_messages DROP wait_time, DROP handle_time');
      }
  }
  ```
* `ProcessedMessage::timeInQueue()` now returns milliseconds instead of seconds.
* `ProcessedMessage::timeToHandle()` now returns milliseconds instead of seconds.
* `ProcessedMessage::timeToProcess()` now returns milliseconds instead of seconds.
* `Snapshot::averageWaitTime()` now returns milliseconds instead of seconds.
* `Snapshot::averageHandlingTime()` now returns milliseconds instead of seconds.
* `Snapshot::averageProcessingTime()` now returns milliseconds instead of seconds.
* The `results` column in the `processed_messages` table is now nullable. Create
  a migration to capture this change. This is to allow for a future feature where
  result processing/storage can be disabled.
