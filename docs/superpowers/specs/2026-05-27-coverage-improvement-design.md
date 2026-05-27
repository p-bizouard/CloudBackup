# Code Coverage Improvement — Design Spec

**Date:** 2026-05-27
**Branch baseline:** `master` (commit `397b893`)
**Author:** brainstorming session

## 1. Goal & Scope

### Goal

Raise project line coverage from **26.18% → ≥70%** in a single bundled PR.
Enforce the new floor in CI by failing the build below 70%.

### In scope

All of `src/`, no `@codeCoverageIgnore` exclusions. Notable cold modules:

- `src/Backup/Source/*` (KubernetesDumpSource, RcloneSource, SftpSource,
  SshfsSource, SshResticSource, ReadOnlySource, BackupSourceRegistry,
  AbstractBackupSource)
- `src/Backup/Storage/*` (KopiaStorageBackend, RcloneStorageBackend,
  StorageBackendRegistry)
- `src/Backup/Ssh/SshKeyMaterializer`
- `src/Command/BackupStartCommand`
- `src/Controller/Admin/*` (11 CRUD + DashboardController)
- `src/Controller/Api/InventoryApiController`
- `src/Controller/BackupController`, `src/Controller/SecurityController`
- `src/Entity/*` remaining (ApiClient, Backup, Host, Kubeconfig, Log,
  OSInstance, OSProject, User)
- `src/EventSubscriber/EasyAdminSubscriber`
- `src/Handler/MonologDoctrineHandler`
- `src/Kernel.php`
- `src/Repository/*` (all 10)
- `src/Security/*` (3 classes)
- `src/Service/MailerService`
- `src/Twig/AppExtension`
- `src/Utils/StringUtils`
- `src/Validator/BackupConfigurationTypeRclone(Validator)`
- Gaps on already-tested modules: BackupConfiguration, Storage,
  BackupSubscriber, DumpSource, OsInstanceSource, ResticStorageBackend,
  ProcessRunner

### Out of scope

Anything outside `src/` per the existing `phpunit.xml.dist <source>` block:
`migrations/`, `tests/`, `bin/`, `config/`, `public/`, `assets/`,
`templates/`.

### Success criteria

1. `vendor/bin/phpunit --coverage-text` reports **≥70%** on the
   `Summary: Lines:` row.
2. CI `tests` job fails the build when global line coverage < 70%.
3. All new tests green; no `markTestSkipped`/`markTestIncomplete`.
4. PHPStan + PHP-CS-Fixer + Rector still pass.
5. No regressions on the existing 111 tests / 298 assertions.

## 2. Architecture & Test Layers

Three test layers correspond to a PHPUnit base class. `tests/` mirrors
`src/`.

### Layer 1 — Pure unit (`PHPUnit\Framework\TestCase`)

Plain class instantiation + mocks. No kernel, no DB. ~ms per test.

Targets: `ApiModel/*`, `Backup/Source/*Source`, `Backup/Storage/*Backend`,
`Backup/Ssh/SshKeyMaterializer`, `Backup/Process/ProcessRunner`,
`Validator/*`, `Utils/StringUtils`, `Twig/AppExtension`,
`Handler/MonologDoctrineHandler`, `Service/MailerService`,
entity getters/setters, registries.

### Layer 2 — Kernel (`Symfony\Bundle\FrameworkBundle\Test\KernelTestCase`)

Boots Symfony container against `cloudbkp-postgres-test` Postgres.
Per-test transaction rollback via `DAMA\DoctrineTestBundle`. Foundry
factories generate fixture entities.

Targets: `Repository/*`, `Command/BackupStartCommand`,
`Security/*`, `EventSubscriber/EasyAdminSubscriber`, service integration
paths not coverable by mocks.

### Layer 3 — Web (`Symfony\Bundle\FrameworkBundle\Test\WebTestCase`)

Boots HTTP kernel; drives `KernelBrowser`. Real HTTP requests against
EasyAdmin and API routes. Exercises `configureCrud` /
`configureFields` / `configureActions` indirectly via request handling.

Targets: `Controller/Admin/*`, `Controller/Api/InventoryApiController`,
`Controller/BackupController`, `Controller/SecurityController`,
`DashboardController`.

### Shared infra

- `tests/bootstrap.php` — extended to load `.env.test`.
- `tests/KernelTestCase.php` — schema bootstrap + transactional rollback
  helper, exposes `getContainer()` and `getEntityManager()`.
- `tests/WebTestCase.php` — extends Symfony WebTestCase, helper
  `loginAsAdmin()` returning `KernelBrowser`.
- `tests/Fixtures/Factory/*` — Foundry factories (see Section 3).

### Coverage attribution (estimate)

| Bucket                                       | Lines | Cumulative | % of 2,639 |
|----------------------------------------------|-------|------------|------------|
| Existing baseline                            |   691 |        691 |     26.18% |
| Layer 1 new + expansions                     |  +600 |      1,291 |     48.92% |
| Layer 2 new                                  |  +400 |      1,691 |     64.07% |
| Layer 3 new (HTTP also covers EasyAdmin DSL) |  +200 |      1,891 |     71.66% |

~1.6% buffer above the 70% gate.

## 3. Test File Inventory + Foundry Factories

### Foundry factories — `tests/Fixtures/Factory/`

```
UserFactory.php                 (admin/regular states)
HostFactory.php
StorageFactory.php              (state per Storage type)
OSProjectFactory.php
OSInstanceFactory.php
KubeconfigFactory.php
ApiClientFactory.php
BackupConfigurationFactory.php  (state per BackupConfiguration TYPE_*)
BackupFactory.php               (success / failed / running)
LogFactory.php
```

### Shared bases — `tests/`

```
KernelTestCase.php
WebTestCase.php
```

### Layer 1 — new test files (26)

```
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
```

Expansions to existing tests (no new files): `BackupConfigurationTest`,
`StorageTest`, `BackupServiceTest`, `BackupSubscriberTest`,
`ProcessRunnerTest`, `DumpSourceTest`, `OsInstanceSourceTest`,
`ResticStorageBackendTest`.

### Layer 2 — new test files (15)

```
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
```

### Layer 3 — new test files (14)

```
tests/Controller/Admin/DashboardControllerTest.php
tests/Controller/Admin/ApiClientCrudControllerTest.php
tests/Controller/Admin/BackupConfigurationCrudControllerTest.php
tests/Controller/Admin/BackupCrudControllerTest.php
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

### Tally

- 10 factories + 2 base classes = **12 infra files**
- Layer 1: **26 new files + 8 expanded**
- Layer 2: **15 new files**
- Layer 3: **14 new files**
- **Total: 55 new test files + 12 infra files = 67 new files, plus
  8 expanded existing tests** (~120–150 test methods,
  ~1,500–2,000 new assertions)

## 4. CI Enforcement + Tooling

### Dependencies — `composer require --dev`

```
dama/doctrine-test-bundle:^8
zenstruck/foundry:^2
symfony/browser-kit:^7
symfony/css-selector:^7
symfony/dom-crawler:^7
```

### Bundle registration — `config/bundles.php`

```php
DAMA\DoctrineTestBundle\DAMADoctrineTestBundle::class => ['test' => true],
Zenstruck\Foundry\ZenstruckFoundryBundle::class => ['dev' => true, 'test' => true],
```

### Test config — `config/packages/test/dama_doctrine_test_bundle.yaml`

```yaml
dama_doctrine_test_bundle:
    enable_static_connection: true
    enable_static_meta_data_cache: true
    enable_static_query_cache: true
```

### `.env.test`

- Local dev: point `DATABASE_URL` at `cloudbkp-postgres-test`
  (host port `8432`, container port `5432`, per
  `docker-compose.yml`). Use `127.0.0.1:8432` from the host.
- CI: a workflow-managed Postgres service container on `localhost:5432`
  (see CI section below).
- Set `KERNEL_CLASS=App\Kernel`.
- Disable mailer (`MAILER_DSN=null://null`) and route the monolog
  doctrine channel to `null` during tests.

### `phpunit.xml.dist` cleanup

- Remove the obsolete `SYMFONY_PHPUNIT_REMOVE` and
  `SYMFONY_PHPUNIT_VERSION` `<server>` entries (legacy bridge config —
  we use PHPUnit 12 inline).
- Add `<extensions>` for DAMA listener.

### CI workflow — `.github/workflows/ci.yml`

Patch the `tests` job:

- Add a `postgres` service container.
- Add a step to create the test schema:
  `php bin/console doctrine:database:create --if-not-exists --env=test`
  then `doctrine:migrations:migrate --no-interaction --env=test`.
- After the PHPUnit step, add an **Enforce coverage floor** step that
  parses `coverage.txt` and fails the job if line coverage < 70%:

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

  PHPUnit's `--coverage-text` summary line format is
  `  Lines:   XX.XX% (covered/total)`. The grep+awk pipeline pulls
  `XX.XX%`, strips the `%`, and compares numerically.

Existing `irongut/CodeCoverageSummary` + sticky PR-comment steps stay.

### Composer scripts

```json
"scripts": {
  "test": "phpunit",
  "test:coverage": "phpunit --coverage-text",
  "test:coverage:html": "phpunit --coverage-html var/coverage"
}
```

## 5. Risks, Mitigations, Open Questions

- **Legacy `SYMFONY_PHPUNIT_VERSION=9.5` in phpunit.xml.dist** — remove
  to avoid bridge surprises.
- **WebTestCase admin login** — `UserFactory::new()->admin()` +
  `KernelBrowser::loginUser()`; one-time helper in `tests/WebTestCase`.
- **EasyAdmin asset pipeline during HTTP tests** — target
  `?crudAction=index/detail/new/edit` URLs and assert HTTP 200; submit
  minimal valid Foundry-built payloads for `new`/`edit`.
- **`MonologDoctrineHandler` writes to DB during tests** — route
  doctrine monolog channel to `null` in `config/packages/test/monolog.yaml`.
- **`MailerService` SMTP** — use `null://null` transport in
  `config/packages/test/mailer.yaml`.
- **`BackupStartCommand` shells out / opens SSH** — replace
  `ProcessRunnerInterface` with a fake via
  `self::getContainer()->set(...)` in the kernel test.
- **`Twig/AppExtension` coverage** — instantiate and call each filter /
  function directly; don't render templates in unit tests.
- **Coverage drift** — hard CI floor at 70%; revisit raising to 75%
  after the baseline has held for two weeks.

### Out-of-spec follow-ups

- Mutation testing (Infection)
- Patch-coverage threshold on PRs (diff-cover / codecov)
- Per-directory thresholds

### Open question

`Kernel.php` is included (no exclusions). It is ~10 lines and is
covered implicitly on every kernel boot. No action required.
