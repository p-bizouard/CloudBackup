# Coverage Improvement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Raise PHPUnit line coverage from 26.18% to ≥70% in a single bundled PR and enforce the new floor in CI.

**Architecture:** Three layered test bases — pure unit (`TestCase`), kernel (`KernelTestCase`) hitting a real Postgres test DB, and web (`WebTestCase`) driving `KernelBrowser` through EasyAdmin and API routes. Fixtures via `zenstruck/foundry` factories. Per-test transactional rollback via `dama/doctrine-test-bundle`. CI gate parses `--coverage-text` summary and fails when line coverage < 70%.

**Tech Stack:** PHP 8.4, Symfony 7, EasyAdmin 4, Doctrine ORM, PHPUnit 12 + pcov, dama/doctrine-test-bundle, zenstruck/foundry, Postgres 16.

---

## File Structure

### New files

```
.env.test                                            (modified)
config/bundles.php                                   (modified)
config/packages/test/dama_doctrine_test_bundle.yaml  (new)
config/packages/test/mailer.yaml                     (new or modified)
config/packages/test/monolog.yaml                    (new or modified)
phpunit.xml.dist                                     (modified)
composer.json                                        (modified)
.github/workflows/ci.yml                             (modified)

tests/KernelTestCase.php                             (new)
tests/WebTestCase.php                                (new)
tests/Fixtures/Factory/ApiClientFactory.php
tests/Fixtures/Factory/BackupConfigurationFactory.php
tests/Fixtures/Factory/BackupFactory.php
tests/Fixtures/Factory/HostFactory.php
tests/Fixtures/Factory/KubeconfigFactory.php
tests/Fixtures/Factory/LogFactory.php
tests/Fixtures/Factory/OSInstanceFactory.php
tests/Fixtures/Factory/OSProjectFactory.php
tests/Fixtures/Factory/StorageFactory.php
tests/Fixtures/Factory/UserFactory.php

# Layer 1 unit — 26 new
tests/ApiModel/BackupEntryTest.php
tests/Backup/Source/AbstractBackupSourceTest.php
tests/Backup/Source/BackupSourceRegistryTest.php
tests/Backup/Source/KubernetesDumpSourceTest.php
tests/Backup/Source/RcloneSourceTest.php
tests/Backup/Source/ReadOnlySourceTest.php
tests/Backup/Source/SftpSourceTest.php
tests/Backup/Source/SshfsSourceTest.php
tests/Backup/Source/SshResticSourceTest.php
tests/Backup/Ssh/SshKeyMaterializerTest.php
tests/Backup/Storage/KopiaStorageBackendTest.php
tests/Backup/Storage/RcloneStorageBackendTest.php
tests/Backup/Storage/StorageBackendRegistryTest.php
tests/Entity/ApiClientTest.php
tests/Entity/BackupTest.php
tests/Entity/HostTest.php
tests/Entity/KubeconfigTest.php
tests/Entity/LogTest.php
tests/Entity/OSInstanceTest.php
tests/Entity/OSProjectTest.php
tests/Entity/UserTest.php
tests/Handler/MonologDoctrineHandlerTest.php
tests/Service/MailerServiceTest.php
tests/Twig/AppExtensionTest.php
tests/Utils/StringUtilsTest.php
tests/Validator/BackupConfigurationTypeRcloneValidatorTest.php

# Layer 2 kernel — 15 new
tests/Repository/ApiClientRepositoryTest.php
tests/Repository/BackupConfigurationRepositoryTest.php
tests/Repository/BackupRepositoryTest.php
tests/Repository/HostRepositoryTest.php
tests/Repository/KubeconfigRepositoryTest.php
tests/Repository/LogRepositoryTest.php
tests/Repository/OSInstanceRepositoryTest.php
tests/Repository/OSProjectRepositoryTest.php
tests/Repository/StorageRepositoryTest.php
tests/Repository/UserRepositoryTest.php
tests/Command/BackupStartCommandTest.php
tests/Security/ApiClientCheckerTest.php
tests/Security/ApiClientLoginSubscriberTest.php
tests/Security/Authentication/AuthenticationSuccessHandlerTest.php
tests/EventSubscriber/EasyAdminSubscriberTest.php

# Layer 3 web — 14 new
tests/Controller/Admin/ApiClientCrudControllerTest.php
tests/Controller/Admin/BackupConfigurationCrudControllerTest.php
tests/Controller/Admin/BackupCrudControllerTest.php
tests/Controller/Admin/DashboardControllerTest.php
tests/Controller/Admin/HostCrudControllerTest.php
tests/Controller/Admin/KubeconfigCrudControllerTest.php
tests/Controller/Admin/LogCrudControllerTest.php
tests/Controller/Admin/OSInstanceCrudControllerTest.php
tests/Controller/Admin/OSProjectCrudControllerTest.php
tests/Controller/Admin/StorageCrudControllerTest.php
tests/Controller/Admin/UserCrudControllerTest.php
tests/Controller/Api/InventoryApiControllerTest.php
tests/Controller/BackupControllerTest.php
tests/Controller/SecurityControllerTest.php
```

### Existing tests to expand (8)

```
tests/Backup/Process/ProcessRunnerTest.php
tests/Backup/Source/DumpSourceTest.php
tests/Backup/Source/OsInstanceSourceTest.php
tests/Backup/Storage/ResticStorageBackendTest.php
tests/Entity/BackupConfigurationTest.php
tests/Entity/StorageTest.php
tests/EventSubscriber/BackupSubscriberTest.php
tests/Service/BackupServiceTest.php
```

---

## Phase 0 — Test Infrastructure

Brings the test runner online with a real Postgres backend, Foundry factories, transactional rollback, and clean test-env config.

### Task 0.1: Install dev dependencies

**Files:**
- Modify: `composer.json` (require-dev section)
- Modify: `composer.lock`

- [ ] **Step 1: Add packages**

Run:
```bash
docker exec cloudbkp-php composer require --dev \
  dama/doctrine-test-bundle:^8 \
  zenstruck/foundry:^2 \
  symfony/browser-kit:^7 \
  symfony/css-selector:^7 \
  symfony/dom-crawler:^7
```

Expected: composer installs packages, `Symfony Flex` may write recipes.

- [ ] **Step 2: Verify autoload**

Run:
```bash
docker exec cloudbkp-php composer dump-autoload
docker exec cloudbkp-php vendor/bin/phpunit --version
```

Expected: PHPUnit 12.x prints, no class-load errors.

- [ ] **Step 3: Commit**

```bash
git add composer.json composer.lock
git commit -m "build(test): add dama/doctrine-test-bundle, foundry, browser-kit, css-selector, dom-crawler"
```

---

### Task 0.2: Register test bundles

**Files:**
- Modify: `config/bundles.php`

- [ ] **Step 1: Add the two bundles**

Open `config/bundles.php` and add inside the return array:

```php
DAMA\DoctrineTestBundle\DAMADoctrineTestBundle::class => ['test' => true],
Zenstruck\Foundry\ZenstruckFoundryBundle::class => ['dev' => true, 'test' => true],
```

(Flex recipe may have already inserted these; if so, skip.)

- [ ] **Step 2: Verify container builds**

Run:
```bash
docker exec cloudbkp-php php bin/console cache:clear --env=test
```

Expected: cache rebuilds without errors.

- [ ] **Step 3: Commit**

```bash
git add config/bundles.php
git commit -m "build(test): register DAMADoctrineTestBundle and ZenstruckFoundryBundle"
```

---

### Task 0.3: DAMA configuration

**Files:**
- Create: `config/packages/test/dama_doctrine_test_bundle.yaml`

- [ ] **Step 1: Write the config file**

```yaml
dama_doctrine_test:
    enable_static_connection: true
    enable_static_meta_data_cache: true
    enable_static_query_cache: true
```

(The filename includes `_bundle`, but the YAML root key is `dama_doctrine_test` — that is the actual extension namespace DAMA registers in its `Configuration::getConfigTreeBuilder()`.)

- [ ] **Step 2: Verify cache still builds**

Run:
```bash
docker exec cloudbkp-php php bin/console cache:clear --env=test
```

Expected: no errors.

- [ ] **Step 3: Commit**

```bash
git add config/packages/test/dama_doctrine_test_bundle.yaml
git commit -m "build(test): enable DAMA static connection + caches"
```

---

### Task 0.4: Test-env mailer & monolog overrides

**Files:**
- Create or modify: `config/packages/test/mailer.yaml`
- Create or modify: `config/packages/test/monolog.yaml`

- [ ] **Step 1: Write mailer.yaml**

```yaml
framework:
    mailer:
        dsn: 'null://null'
```

- [ ] **Step 2: Write monolog.yaml**

The project's `MonologDoctrineHandler` listens on the `database` channel (hardcoded in `src/Handler/MonologDoctrineHandler.php`). Override that channel to a `null` handler in the test env:

```yaml
monolog:
    handlers:
        database:
            type: 'null'
            level: debug
            channels: ['database']
```

Do NOT also override the `main` handler — the existing `when@test` block in `config/packages/monolog.yaml` already wraps it in `fingers_crossed` with `excluded_http_codes`, and Symfony's monolog config merger refuses to switch its `type` to `null` while those keys remain. Test output is already quiet for non-error paths thanks to that fingers-crossed handler.

- [ ] **Step 3: Verify cache still builds**

Run:
```bash
docker exec cloudbkp-php php bin/console cache:clear --env=test
```

- [ ] **Step 4: Commit**

```bash
git add config/packages/test/mailer.yaml config/packages/test/monolog.yaml
git commit -m "build(test): null mailer + null doctrine monolog channel in test env"
```

---

### Task 0.5: `.env.test` adjustments

**Files:**
- Modify: `.env.test`

- [ ] **Step 1: Read current .env.test**

Run: `cat .env.test`

- [ ] **Step 2: Ensure these keys are set (add or replace)**

The repo defines a `postgres_test` compose service (container `cloudbkp-postgres-test`, image `postgres:16-alpine`) with env vars `POSTGRES_USER=${POSTGRES_TEST_USER:-db_test}`, `POSTGRES_PASSWORD=${POSTGRES_TEST_PASSWORD:-db_test}`, `POSTGRES_DB=${POSTGRES_TEST_DB:-db_test}`, host-port mapping `${DATABASE_TEST_PORT:-8432}:5432`. PHPUnit runs from inside the `cloudbkp-php` container, which shares the Docker network with `postgres_test`, so the in-container DSN uses the **service name + internal port 5432**:

```dotenv
KERNEL_CLASS='App\Kernel'
APP_SECRET='$ecretf0rt3st'
SYMFONY_DEPRECATIONS_HELPER=999999
PANTHER_APP_ENV=panther
PANTHER_ERROR_SCREENSHOT_DIR=./var/error-screenshots
DATABASE_URL="postgresql://db_test:db_test@postgres_test:5432/db_test?serverVersion=16&charset=utf8"
```

`MAILER_DSN` is intentionally NOT set here because Task 0.4 already redirects mail to `null://null` via `config/packages/test/mailer.yaml`. Doctrine in the test env auto-suffixes the database name, so the actual test DB becomes `db_test_test`. CI overrides `DATABASE_URL` to its own service container (see Task 6.1).

- [ ] **Step 3: Verify**

Run:
```bash
docker exec cloudbkp-php php bin/console debug:container --env=test --parameter=database_url
```

Expected: the patched DSN prints.

- [ ] **Step 4: Commit**

```bash
git add .env.test
git commit -m "build(test): point DATABASE_URL at cloudbkp-postgres-test (port 8432)"
```

---

### Task 0.6: Clean up `phpunit.xml.dist`

**Files:**
- Modify: `phpunit.xml.dist`

- [ ] **Step 1: Remove obsolete bridge `<server>` entries**

Delete these two lines from the `<php>` block:

```xml
<server name="SYMFONY_PHPUNIT_REMOVE" value=""/>
<server name="SYMFONY_PHPUNIT_VERSION" value="9.5"/>
```

- [ ] **Step 2: Add DAMA extension**

Inside `<phpunit>`, add (if not already present from a Flex recipe):

```xml
<extensions>
    <bootstrap class="DAMA\DoctrineTestBundle\PHPUnit\PHPUnitExtension"/>
</extensions>
```

- [ ] **Step 3: Run existing tests to verify no regressions**

Run: `docker exec cloudbkp-php vendor/bin/phpunit`
Expected: 111 tests pass.

- [ ] **Step 4: Commit**

```bash
git add phpunit.xml.dist
git commit -m "build(test): drop symfony/phpunit-bridge legacy server vars, add DAMA extension"
```

---

### Task 0.7: Composer scripts

**Files:**
- Modify: `composer.json` (scripts section)

- [ ] **Step 1: Add three scripts**

Inside `"scripts": { ... }`:

```json
"test": "vendor/bin/phpunit",
"test:coverage": "php -d pcov.enabled=1 -d pcov.directory=src vendor/bin/phpunit --coverage-text",
"test:coverage:html": "php -d pcov.enabled=1 -d pcov.directory=src vendor/bin/phpunit --coverage-html var/coverage"
```

- [ ] **Step 2: Verify**

Run: `docker exec cloudbkp-php composer test`
Expected: 111 tests pass.

- [ ] **Step 3: Commit**

```bash
git add composer.json
git commit -m "build(test): composer scripts for test/test:coverage/test:coverage:html"
```

---

### Task 0.8: `tests/KernelTestCase.php` base

**Files:**
- Create: `tests/KernelTestCase.php`
- Test: covered transitively by every Layer 2 / Layer 3 test that uses it.

- [ ] **Step 1: Write the base class**

```php
<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase as SymfonyKernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

abstract class KernelTestCase extends SymfonyKernelTestCase
{
    use Factories;
    use ResetDatabase;

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
```

- [ ] **Step 2: Run existing tests**

Run: `docker exec cloudbkp-php vendor/bin/phpunit`
Expected: 111 tests pass (nothing references the new base yet).

- [ ] **Step 3: Commit**

```bash
git add tests/KernelTestCase.php
git commit -m "test: base App\\Tests\\KernelTestCase with Foundry traits"
```

---

### Task 0.9: `tests/WebTestCase.php` base

**Files:**
- Create: `tests/WebTestCase.php`

Because `UserFactory` does not exist until Task 1.1, this task writes a MINIMAL base now and the login helpers (`createAdminClient`, `asUser`) are added when the factory lands.

- [ ] **Step 1: Write the minimal base class**

```php
<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase as SymfonyWebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

abstract class WebTestCase extends SymfonyWebTestCase
{
    use Factories;
    use ResetDatabase;
}
```

The `createAdminClient(): KernelBrowser` and `asUser(User $user): KernelBrowser` helpers will be added as part of Task 1.1 once `UserFactory` exists.

- [ ] **Step 2: Run existing tests**

Run: `docker exec cloudbkp-php vendor/bin/phpunit`
Expected: 111 tests pass.

- [ ] **Step 3: Commit**

```bash
git add tests/WebTestCase.php
git commit -m "test: base App\\Tests\\WebTestCase with admin login helper"
```

---

### Task 0.10: ~~Test DB bootstrap script~~ — SKIPPED

Foundry's `ResetDatabase` trait (already wired in the `KernelTestCase` and `WebTestCase` bases from Tasks 0.8 + 0.9) handles schema reset itself: it drops + recreates the schema before each test class that uses the trait, and caches migrations on first run. A bootstrap-level drop+create+migrate is redundant and would also slow down pure-unit tests that never touch the DB. Skipping this task.

If a future need arises for a forced clean DB at suite start (e.g. data corruption across runs), revisit by adding a small `tests/bootstrap.php` block guarded by an env var, but do not enable by default.

---

## Phase 1 — Foundry Factories

Each factory is a small file with predictable structure. After Phase 0 finishes, fixtures become available to every Layer 2 / 3 test.

For every factory: follow the same TDD-ish loop — write a smoke test that creates one instance, run it, then commit. The factory is "done" when `Factory::createOne()` returns a persisted entity that satisfies all NOT-NULL columns.

### Task 1.1: UserFactory

**Files:**
- Create: `tests/Fixtures/Factory/UserFactory.php`
- Test: `tests/Fixtures/Factory/UserFactoryTest.php` (smoke)

- [ ] **Step 1: Write the failing smoke test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\User;
use App\Tests\KernelTestCase;

final class UserFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsUser(): void
    {
        $user = UserFactory::createOne();

        $this->assertNotNull($user->getId());
        $this->assertInstanceOf(User::class, $user->_real());
    }

    public function testAdminStateAssignsRoleAdmin(): void
    {
        $user = UserFactory::new()->admin()->create();

        $this->assertContains('ROLE_ADMIN', $user->_real()->getRoles());
    }
}
```

- [ ] **Step 2: Run the test, confirm failure**

Run:
```bash
docker exec cloudbkp-php vendor/bin/phpunit tests/Fixtures/Factory/UserFactoryTest.php
```

Expected: error "class UserFactory not found".

- [ ] **Step 3: Write the factory**

First, peek at `src/Entity/User.php` to confirm the column list, then create `tests/Fixtures/Factory/UserFactory.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<User>
 */
final class UserFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return User::class;
    }

    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'roles' => ['ROLE_USER'],
            'password' => 'password-placeholder',
        ];
    }

    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(function (User $user): void {
            /** @var UserPasswordHasherInterface $hasher */
            $hasher = self::container()->get(UserPasswordHasherInterface::class);
            $user->setPassword($hasher->hashPassword($user, 'password'));
        });
    }
}
```

If `User` lacks `setPassword`/`getRoles` setters, drop the hasher hook and use a precomputed bcrypt string directly in `defaults()`.

- [ ] **Step 4: Run the test, confirm pass**

Run:
```bash
docker exec cloudbkp-php vendor/bin/phpunit tests/Fixtures/Factory/UserFactoryTest.php
```

Expected: 2 tests pass.

- [ ] **Step 5: Commit**

```bash
git add tests/Fixtures/Factory/UserFactory.php tests/Fixtures/Factory/UserFactoryTest.php
git commit -m "test(factory): UserFactory with admin state"
```

---

### Task 1.2: HostFactory

**Files:**
- Create: `tests/Fixtures/Factory/HostFactory.php`
- Test: `tests/Fixtures/Factory/HostFactoryTest.php`

- [ ] **Step 1: Read `src/Entity/Host.php`**

Capture the NOT-NULL columns (`ip`, `port`, `login`, etc.) and validators.

- [ ] **Step 2: Write the smoke test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Host;
use App\Tests\KernelTestCase;

final class HostFactoryTest extends KernelTestCase
{
    public function testCreateOnePersistsHost(): void
    {
        $host = HostFactory::createOne();

        $this->assertNotNull($host->getId());
        $this->assertInstanceOf(Host::class, $host->_real());
    }
}
```

- [ ] **Step 3: Run, confirm failure** (class not found).

- [ ] **Step 4: Write the factory**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Fixtures\Factory;

use App\Entity\Host;
use Zenstruck\Foundry\Persistence\PersistentProxyObjectFactory;

/**
 * @extends PersistentProxyObjectFactory<Host>
 */
final class HostFactory extends PersistentProxyObjectFactory
{
    public static function class(): string
    {
        return Host::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => self::faker()->unique()->domainName(),
            'ip' => self::faker()->ipv4(),
            'port' => 22,
            'login' => 'root',
        ];
    }
}
```

Populate every NOT-NULL field discovered in Step 1.

- [ ] **Step 5: Run, confirm pass**

- [ ] **Step 6: Commit**

```bash
git add tests/Fixtures/Factory/HostFactory.php tests/Fixtures/Factory/HostFactoryTest.php
git commit -m "test(factory): HostFactory"
```

---

### Task 1.3: StorageFactory

**Files:**
- Create: `tests/Fixtures/Factory/StorageFactory.php`
- Test: `tests/Fixtures/Factory/StorageFactoryTest.php`

Same TDD loop. `Storage` has multiple `TYPE_*` constants — write one state method per type (e.g., `->rclone()`, `->s3()`, `->mysql()`, `->postgres()`, `->osInstance()`, `->kubeconfig()`) that fills the type-specific NOT-NULL columns. The smoke test exercises each state.

- [ ] **Step 1: Read `src/Entity/Storage.php` carefully** — note each `TYPE_*` constant and which columns are required for that type.

- [ ] **Step 2: Test (one method per type), then factory, then commit** — same pattern as 1.1.

```bash
git commit -m "test(factory): StorageFactory with state per Storage type"
```

---

### Tasks 1.4–1.10: Remaining factories

For each of the following, apply the same TDD pattern as Task 1.1/1.2 (read entity → smoke test → factory → pass → commit):

| Task | File | Entity | Notes |
|------|------|--------|-------|
| 1.4 | `OSProjectFactory` | `OSProject` | depends on `StorageFactory` for S3 inventory link if present |
| 1.5 | `OSInstanceFactory` | `OSInstance` | depends on `OSProjectFactory` |
| 1.6 | `KubeconfigFactory` | `Kubeconfig` | uses sample kubeconfig YAML string |
| 1.7 | `ApiClientFactory` | `ApiClient` | hash the token via the entity's setter |
| 1.8 | `BackupConfigurationFactory` | `BackupConfiguration` | state per `TYPE_*` constant + per `PERIODICITY_*`; depends on `HostFactory`, `StorageFactory` |
| 1.9 | `BackupFactory` | `Backup` | states: `success()`, `failed()`, `running()`; depends on `BackupConfigurationFactory` |
| 1.10 | `LogFactory` | `Log` | state per `LEVEL_*` |

Each task: ONE commit, ONE factory file, ONE smoke test file. Same five-step structure.

---

## Phase 2 — Layer 1 (pure unit) tests

26 new test files. For each: a single TDD task with the pattern below.

**Per-task structure (use this for every task in this phase):**

- [ ] **Step 1: Read the target source file** to enumerate public methods, branches, and edge cases.
- [ ] **Step 2: Write failing tests** — one method per public method, plus one per non-trivial branch. Assert on real return values and side effects. Use `PHPUnit\Framework\TestCase` directly (no kernel). Mock collaborators with `$this->createMock(...)`.
- [ ] **Step 3: Run the test file** and confirm every test is RED (or, where the implementation is already correct, GREEN — for an existing class with no test, every test should pass first time. Failures here mean a real bug — fix it in a follow-up commit.)
- [ ] **Step 4: Iterate** until coverage of the target class is ≥85% (verify with `--coverage-text --filter <ClassName>` or by reading the coverage report for that file).
- [ ] **Step 5: Commit** with `test: cover <ClassName> via Layer-1 unit tests`.

**The 26 tasks:**

| # | Test file | Target class | Assertions to cover |
|---|-----------|--------------|---------------------|
| 2.1 | `tests/ApiModel/BackupEntryTest.php` | `App\ApiModel\BackupEntry` | constructor → public properties round-trip; JSON serialization |
| 2.2 | `tests/Backup/Source/AbstractBackupSourceTest.php` | `App\Backup\Source\AbstractBackupSource` | shared protected helpers — exercise via an anonymous concrete subclass |
| 2.3 | `tests/Backup/Source/BackupSourceRegistryTest.php` | `App\Backup\Source\BackupSourceRegistry` | registry returns expected source per BC type; throws on unknown type |
| 2.4 | `tests/Backup/Source/KubernetesDumpSourceTest.php` | `App\Backup\Source\KubernetesDumpSource` | command building with mocked process runner; error path on non-zero exit |
| 2.5 | `tests/Backup/Source/RcloneSourceTest.php` | `App\Backup\Source\RcloneSource` | rclone command shape; remote vs local path branches |
| 2.6 | `tests/Backup/Source/ReadOnlySourceTest.php` | `App\Backup\Source\ReadOnlySource` | refuses writes; permits reads |
| 2.7 | `tests/Backup/Source/SftpSourceTest.php` | `App\Backup\Source\SftpSource` | sftp command shape; SSH option propagation |
| 2.8 | `tests/Backup/Source/SshfsSourceTest.php` | `App\Backup\Source\SshfsSource` | mount/unmount lifecycle |
| 2.9 | `tests/Backup/Source/SshResticSourceTest.php` | `App\Backup\Source\SshResticSource` | restic+ssh command composition |
| 2.10 | `tests/Backup/Ssh/SshKeyMaterializerTest.php` | `App\Backup\Ssh\SshKeyMaterializer` | writes key to tmp, cleans up, throws on missing |
| 2.11 | `tests/Backup/Storage/KopiaStorageBackendTest.php` | `App\Backup\Storage\KopiaStorageBackend` | repo create/check/connect commands; failure modes |
| 2.12 | `tests/Backup/Storage/RcloneStorageBackendTest.php` | `App\Backup\Storage\RcloneStorageBackend` | listremotes parsing; size queries |
| 2.13 | `tests/Backup/Storage/StorageBackendRegistryTest.php` | `App\Backup\Storage\StorageBackendRegistry` | resolves backend per type; unknown throws |
| 2.14 | `tests/Entity/ApiClientTest.php` | `App\Entity\ApiClient` | getters/setters; token regeneration |
| 2.15 | `tests/Entity/BackupTest.php` | `App\Entity\Backup` | status transitions; size formatting |
| 2.16 | `tests/Entity/HostTest.php` | `App\Entity\Host` | accessors; stringable |
| 2.17 | `tests/Entity/KubeconfigTest.php` | `App\Entity\Kubeconfig` | accessors; namespace handling |
| 2.18 | `tests/Entity/LogTest.php` | `App\Entity\Log` | level constants; accessor coverage |
| 2.19 | `tests/Entity/OSInstanceTest.php` | `App\Entity\OSInstance` | accessors; project link |
| 2.20 | `tests/Entity/OSProjectTest.php` | `App\Entity\OSProject` | inventory list manipulation |
| 2.21 | `tests/Entity/UserTest.php` | `App\Entity\User` | UserInterface methods (roles, identifier, eraseCredentials) |
| 2.22 | `tests/Handler/MonologDoctrineHandlerTest.php` | `App\Handler\MonologDoctrineHandler` | record write with mocked EM; severity threshold filtering |
| 2.23 | `tests/Service/MailerServiceTest.php` | `App\Service\MailerService` | mailer interaction with mocked transport; subject/body assembly |
| 2.24 | `tests/Twig/AppExtensionTest.php` | `App\Twig\AppExtension` | every filter + function called directly |
| 2.25 | `tests/Utils/StringUtilsTest.php` | `App\Utils\StringUtils` | every public method, including the currently-untested ones |
| 2.26 | `tests/Validator/BackupConfigurationTypeRcloneValidatorTest.php` | `App\Validator\BackupConfigurationTypeRcloneValidator` | violation paths + the early-return paths; use Symfony `ConstraintValidatorTestCase` |

**Example: full TDD code for Task 2.25 (StringUtils — concrete reference)**

- [ ] **Step 1: Read `src/Utils/StringUtils.php`** — confirm method list (e.g., `humanFileSize`, `slugify`, `mask`, etc.).

- [ ] **Step 2: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Utils;

use App\Utils\StringUtils;
use PHPUnit\Framework\TestCase;

final class StringUtilsTest extends TestCase
{
    /**
     * @dataProvider humanFileSizeProvider
     */
    public function testHumanFileSize(int $bytes, string $expected): void
    {
        $this->assertSame($expected, StringUtils::humanFileSize($bytes));
    }

    public static function humanFileSizeProvider(): iterable
    {
        yield 'zero' => [0, '0 B'];
        yield 'bytes' => [512, '512 B'];
        yield 'kb' => [2048, '2 KB'];
        yield 'mb' => [5 * 1024 * 1024, '5 MB'];
        yield 'gb' => [3 * 1024 * 1024 * 1024, '3 GB'];
    }
}
```

(Add one `@dataProvider` block per public method.)

- [ ] **Step 3: Run, confirm pass** (the methods already exist).

Run: `docker exec cloudbkp-php vendor/bin/phpunit tests/Utils/StringUtilsTest.php`
Expected: PASS, coverage of `StringUtils` → 100%.

- [ ] **Step 4: Commit**

```bash
git commit -m "test: cover App\\Utils\\StringUtils with data-provider table tests"
```

Repeat that structure for tasks 2.1–2.24 and 2.26.

---

## Phase 3 — Existing test expansions

For each existing test file, write tests covering the previously-uncovered branches (referenced lines come from the Section 1 baseline coverage report).

### Task 3.1: `tests/Entity/BackupConfigurationTest.php`

Target: lift `App\Entity\BackupConfiguration` from 54% → ≥85%.

- [ ] **Step 1: Run** `docker exec cloudbkp-php php -d pcov.enabled=1 -d pcov.directory=src vendor/bin/phpunit --coverage-text --filter BackupConfiguration` and capture the per-line miss list (via `--coverage-html` for line detail).
- [ ] **Step 2: Add one test method per uncovered branch.** Typically these are: new getter/setter pairs (`getRestoreDestination`, `getRestoreTargetDbUser`, etc. only on the feat branch — skip on master), conditional formula methods (`isInventoryEnabled`, `getEffectiveStorage`, etc.), `__toString`, lifecycle callbacks if any.
- [ ] **Step 3: Run and confirm green + coverage delta.**
- [ ] **Step 4: Commit** with `test(entity): cover remaining BackupConfiguration branches`.

### Task 3.2: `tests/Entity/StorageTest.php`

Target: 41% → ≥85%. Same pattern: cover every TYPE-specific branch, every accessor, every formula.

### Task 3.3: `tests/Service/BackupServiceTest.php`

Target: 72% → ≥90%. Cover the error paths (process failure, storage backend rejection) plus the inventory + size-check branches.

### Task 3.4: `tests/EventSubscriber/BackupSubscriberTest.php`

Target: 69% → ≥85%. Cover the warning/critical email branches, retry path, and the no-op branch.

### Task 3.5: `tests/Backup/Process/ProcessRunnerTest.php`

Target: 55% lines / 0% methods → ≥85%. Cover the streaming output path, timeout path, non-zero exit, signal path.

### Task 3.6: `tests/Backup/Source/DumpSourceTest.php`

Target: 32% → ≥80%. Cover postgres vs mysql branches, error paths, fragment listing.

### Task 3.7: `tests/Backup/Source/OsInstanceSourceTest.php`

Target: 20% → ≥75%. Cover snapshot creation, volume listing, snapshot deletion, error paths.

### Task 3.8: `tests/Backup/Storage/ResticStorageBackendTest.php`

Target: 30% → ≥80%. Cover `blob stats --raw` parsing, snapshot listing, retention enforcement, init/check failure modes.

Each expansion is its own commit.

---

## Phase 4 — Layer 2 (kernel) tests

15 new files. Each follows the same TDD loop:

- [ ] **Step 1:** Read the target class; list methods to cover.
- [ ] **Step 2:** Write failing tests extending `App\Tests\KernelTestCase`. Persist fixtures via factories (`HostFactory::createOne()`, etc.). Assert on returned data + DB state.
- [ ] **Step 3:** Run the file. Confirm pass.
- [ ] **Step 4:** Iterate to ≥80% on the target.
- [ ] **Step 5:** Commit.

### Task 4.1: `tests/Repository/HostRepositoryTest.php` — reference example

**Files:**
- Create: `tests/Repository/HostRepositoryTest.php`

- [ ] **Step 1: Read** `src/Repository/HostRepository.php`.

- [ ] **Step 2: Write the test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Host;
use App\Repository\HostRepository;
use App\Tests\Fixtures\Factory\HostFactory;
use App\Tests\KernelTestCase;

final class HostRepositoryTest extends KernelTestCase
{
    private HostRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(HostRepository::class);
    }

    public function testFindAllReturnsPersistedHosts(): void
    {
        HostFactory::createMany(3);

        $hosts = $this->repository->findAll();

        $this->assertCount(3, $hosts);
        $this->assertContainsOnlyInstancesOf(Host::class, $hosts);
    }

    public function testFindByIp(): void
    {
        $host = HostFactory::createOne(['ip' => '10.0.0.42']);

        $found = $this->repository->findOneBy(['ip' => '10.0.0.42']);

        $this->assertNotNull($found);
        $this->assertSame($host->getId(), $found->getId());
    }

    // Add one test per custom query method in HostRepository.
}
```

- [ ] **Step 3: Run**

```bash
docker exec cloudbkp-php vendor/bin/phpunit tests/Repository/HostRepositoryTest.php
```

Expected: PASS, DB rolled back per test.

- [ ] **Step 4: Commit**

```bash
git commit -m "test(repo): cover HostRepository"
```

### Tasks 4.2–4.10: Other repository tests

Same pattern for `ApiClientRepository`, `BackupConfigurationRepository`, `BackupRepository`, `KubeconfigRepository`, `LogRepository`, `OSInstanceRepository`, `OSProjectRepository`, `StorageRepository`, `UserRepository`. Each test exercises:
- `findAll`/`findOneBy` on factory-created entities
- Every custom query method (find by status, by date range, etc.)
- Edge cases (empty result, multiple matches)

One commit per repository.

### Task 4.11: `tests/Command/BackupStartCommandTest.php`

- [ ] **Step 1: Read** `src/Command/BackupStartCommand.php`.

- [ ] **Step 2: Write the test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Backup\Process\ProcessRunnerInterface;
use App\Tests\Fixtures\Factory\BackupConfigurationFactory;
use App\Tests\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class BackupStartCommandTest extends KernelTestCase
{
    public function testExecuteRunsBackupConfiguredByName(): void
    {
        $bc = BackupConfigurationFactory::createOne(['name' => 'nightly']);

        $kernel = self::bootKernel();
        $fakeRunner = $this->createMock(ProcessRunnerInterface::class);
        $fakeRunner->method('run')->willReturn(/* fake ProcessOutcome */);
        self::getContainer()->set(ProcessRunnerInterface::class, $fakeRunner);

        $app = new Application($kernel);
        $tester = new CommandTester($app->find('app:backup:start'));
        $tester->execute(['name' => 'nightly']);

        $this->assertSame(0, $tester->getStatusCode());
    }

    // Add one method per command option / failure path.
}
```

- [ ] **Step 3: Run, confirm pass.**

- [ ] **Step 4: Commit** with `test(command): cover BackupStartCommand`.

### Tasks 4.12–4.15: Security + EventSubscriber

- `tests/Security/ApiClientCheckerTest.php` — boot kernel, instantiate checker, assert allowed/denied
- `tests/Security/ApiClientLoginSubscriberTest.php` — dispatch login event, assert subscriber side effects
- `tests/Security/Authentication/AuthenticationSuccessHandlerTest.php` — fake request, assert redirect/response
- `tests/EventSubscriber/EasyAdminSubscriberTest.php` — dispatch admin events, assert subscriber transforms

Same TDD loop, one commit per file.

---

## Phase 5 — Layer 3 (web) tests

14 new files. Each test class extends `App\Tests\WebTestCase` and drives the admin browser through a CRUD's `index → new → edit → detail → delete` cycle. EasyAdmin DSL methods (`configureCrud`, `configureFields`, `configureActions`) are executed during real request handling, so they're covered automatically.

### Task 5.1: `tests/Controller/Admin/DashboardControllerTest.php` — reference example

**Files:**
- Create: `tests/Controller/Admin/DashboardControllerTest.php`

- [ ] **Step 1: Read** `src/Controller/Admin/DashboardController.php` — list its menu items and configured routes.

- [ ] **Step 2: Write the test**

```php
<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Tests\WebTestCase;

final class DashboardControllerTest extends WebTestCase
{
    public function testIndexRespondsOk(): void
    {
        $client = $this->createAdminClient();
        $client->request('GET', '/admin');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1, h2', 'Dashboard');
    }

    public function testMenuListsBackups(): void
    {
        $client = $this->createAdminClient();
        $crawler = $client->request('GET', '/admin');

        $this->assertResponseIsSuccessful();
        $this->assertGreaterThan(0, $crawler->filter('a:contains("Backups")')->count());
    }

    public function testAnonymousIsRedirected(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        $this->assertResponseRedirects();
    }
}
```

- [ ] **Step 3: Run**

```bash
docker exec cloudbkp-php vendor/bin/phpunit tests/Controller/Admin/DashboardControllerTest.php
```

Expected: 3 tests pass.

- [ ] **Step 4: Commit** with `test(controller): cover DashboardController`.

### Tasks 5.2–5.12: CRUD controllers

For each CRUD controller, write a test class with these methods (adapting the entity factory + URL):

```php
public function testIndexRespondsOk(): void
{
    HostFactory::createMany(2); // change per CRUD
    $client = $this->createAdminClient();
    $client->request('GET', '/admin?crudControllerFqcn=App\Controller\Admin\HostCrudController&crudAction=index');
    $this->assertResponseIsSuccessful();
}

public function testNewFormRenders(): void
{
    $client = $this->createAdminClient();
    $client->request('GET', '/admin?crudControllerFqcn=...&crudAction=new');
    $this->assertResponseIsSuccessful();
}

public function testDetailRendersExistingEntity(): void
{
    $host = HostFactory::createOne();
    $client = $this->createAdminClient();
    $client->request('GET', "/admin?crudControllerFqcn=...&crudAction=detail&entityId={$host->getId()}");
    $this->assertResponseIsSuccessful();
}

public function testEditFormRenders(): void
{
    $host = HostFactory::createOne();
    $client = $this->createAdminClient();
    $client->request('GET', "/admin?crudControllerFqcn=...&crudAction=edit&entityId={$host->getId()}");
    $this->assertResponseIsSuccessful();
}
```

Tip: in EasyAdmin 4, the easiest way to compute the URL is to use `AdminUrlGenerator` inside the test or to hard-code the `crudControllerFqcn` query parameter. The latter is more brittle but explicit. Prefer using the generator:

```php
$url = self::getContainer()->get(AdminUrlGenerator::class)
    ->setController(HostCrudController::class)
    ->setAction('index')
    ->generateUrl();
```

For controllers with custom actions (e.g., `BackupCrudController::download`, `BackupConfigurationCrudController::test`, etc.), add one test method per custom action.

Tasks 5.2–5.12 each cover one CRUD controller (`ApiClient`, `BackupConfiguration`, `Backup`, `Host`, `Kubeconfig`, `Log`, `OSInstance`, `OSProject`, `Storage`, `User`).

One commit per controller.

### Task 5.13: `tests/Controller/Api/InventoryApiControllerTest.php`

```php
public function testInventoryDumpReturnsJson(): void
{
    $apiClient = ApiClientFactory::createOne();
    $client = static::createClient();
    $client->request('GET', '/api/inventory.json', server: [
        'HTTP_X_API_TOKEN' => $apiClient->getPlaintextToken(), // adapt to real auth header
    ]);

    $this->assertResponseIsSuccessful();
    $this->assertJson($client->getResponse()->getContent());
}

public function testUnauthorizedWithoutToken(): void
{
    $client = static::createClient();
    $client->request('GET', '/api/inventory.json');
    $this->assertResponseStatusCodeSame(401);
}
```

Adapt to the actual API auth mechanism (`src/Security/Authentication/*`).

### Task 5.14: `tests/Controller/BackupControllerTest.php` + `tests/Controller/SecurityControllerTest.php`

Standalone routes. Hit each route, assert 200/302/401 appropriately, and assert template content with `assertSelectorTextContains` where relevant.

One commit per file.

---

## Phase 6 — CI enforcement

### Task 6.1: Postgres service container + test DB bootstrap

**Files:**
- Modify: `.github/workflows/ci.yml`

- [ ] **Step 1: Add a `services` block to the `tests` job** above `steps:`:

```yaml
services:
  postgres:
    image: postgres:16-alpine
    env:
      POSTGRES_USER: app
      POSTGRES_PASSWORD: app
      POSTGRES_DB: app_test
    ports:
      - 5432:5432
    options: >-
      --health-cmd pg_isready
      --health-interval 10s
      --health-timeout 5s
      --health-retries 5
```

- [ ] **Step 2: Add `DATABASE_URL` env to the job** (so `.env.test`'s value is overridden in CI):

```yaml
env:
  DATABASE_URL: "postgresql://app:app@127.0.0.1:5432/app_test?serverVersion=16&charset=utf8"
  APP_ENV: test
```

- [ ] **Step 3: Push, watch the CI run.** Confirm Postgres comes up healthy and the existing 111 tests + any new ones from earlier phases still pass.

- [ ] **Step 4: Commit**

```bash
git add .github/workflows/ci.yml
git commit -m "ci(tests): add postgres service container + DATABASE_URL override"
```

### Task 6.2: Coverage floor gate

**Files:**
- Modify: `.github/workflows/ci.yml`

- [ ] **Step 1: Add a new step right after the existing PHPUnit step:**

```yaml
- name: Enforce coverage floor
  run: |
    COVERAGE=$(grep -m1 '^  Lines:' coverage.txt | awk '{print $2}' | tr -d '%')
    echo "Line coverage: ${COVERAGE}%"
    awk -v c="$COVERAGE" 'BEGIN { exit (c+0 >= 70) ? 0 : 1 }' || {
      echo "::error::Coverage ${COVERAGE}% < 70% floor"
      exit 1
    }
```

- [ ] **Step 2: Push, confirm the step succeeds** (it must, since by this point coverage is ≥70%).

- [ ] **Step 3: Test the gate** by temporarily lowering coverage in a throwaway commit (e.g. delete a test) and confirm the workflow fails. Revert.

- [ ] **Step 4: Commit**

```bash
git add .github/workflows/ci.yml
git commit -m "ci(tests): fail build when line coverage < 70%"
```

---

## Phase 7 — Final verification

### Task 7.1: Full-suite local run

- [ ] **Step 1: Run**

```bash
docker exec cloudbkp-php php -d pcov.enabled=1 -d pcov.directory=src vendor/bin/phpunit --coverage-text --colors=never 2>&1 | tee coverage.txt
```

Expected:
- All tests green.
- `Summary: Lines: ≥70%`.

- [ ] **Step 2: If below 70%**, identify the lowest-covered remaining file (`grep -E '^[A-Z]|Lines:' coverage.txt | sort -k2 -n | head -20`), write a follow-up test task in this plan, and execute it.

### Task 7.2: PHPStan + CS-Fixer + Rector still green

- [ ] **Step 1: Run all three**

```bash
docker exec cloudbkp-php vendor/bin/phpstan
docker exec cloudbkp-php sh -c "PHP_CS_FIXER_IGNORE_ENV=1 vendor/bin/php-cs-fixer fix --dry-run --diff"
docker exec cloudbkp-php vendor/bin/rector --dry-run
```

Expected: all three pass.

- [ ] **Step 2: If any fail**, fix and commit (`style: ...` / `chore(static): ...`).

### Task 7.3: Push and open PR

- [ ] **Step 1: Push** the branch and open the PR. Title: `test: lift coverage to ≥70% + enforce floor in CI`.

- [ ] **Step 2: Confirm** the CI summary comment posts the new coverage figure on the PR and the workflow is green.

- [ ] **Step 3: Add** a checklist to the PR description summarizing the phases for review.

---

## Per-phase ordering note

Phases must execute strictly in order: 0 → 1 → 2/3 → 4 → 5 → 6 → 7. Within Phase 2 and Phase 3 the per-file tasks are independent and can be done in any order. Same for Phase 4 (after 4.1 reference is done) and Phase 5 (after 5.1 reference is done).

## Coverage tracking during execution

After each phase, run:

```bash
docker exec cloudbkp-php php -d pcov.enabled=1 -d pcov.directory=src vendor/bin/phpunit --coverage-text --colors=never | grep -A 4 '^ Summary:'
```

Expected progression:

| Phase | Expected line coverage |
|-------|------------------------|
| After Phase 0–1 (infra only) | ~26% (baseline) |
| After Phase 2 (unit) | ~48% |
| After Phase 3 (expansions) | ~55% |
| After Phase 4 (kernel) | ~64% |
| After Phase 5 (web) | ~72% |
| After Phase 6 (CI gate) | ~72% |

If actual coverage diverges by more than 5 percentage points from the expected, add follow-up tests in the lowest-covered modules before continuing.
