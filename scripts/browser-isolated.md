# Isolated browser runner

Run from the repository root after installing locked PHP/Node dependencies and building assets. This entrypoint requires PHP 8.4 on macOS/Linux with `pcntl` and `posix`; it fails before launch when these process-control functions are unavailable. Windows browser instructions use a different entrypoint.

Prepare a private environment file outside Git, mode0600, based on `backend/.env.browser.example`. Supply a dedicated, disposable MySQL test database/account, its password, a valid test `APP_KEY`, and exact allowlists. Tests can recreate the allowlisted database. Never select a development or production database.

For the B19 full-profile group, the relevant settings are:

```dotenv
APP_ENV=testing
APP_URL=http://127.0.0.1:8001
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=marketcrm_browser_test
DB_USERNAME=marketcrm_browser_test
CRM_TEST_DATABASES=marketcrm_browser_test
CRM_TEST_HOSTS=127.0.0.1
CRM_SCHEMA_PROFILE=full
CRM_PAYMENTS_ENABLED=true
CHROME_BINARY=/absolute/path/to/chrome-headless-shell
DUSK_CHROMEDRIVER_PATH=/absolute/path/to/chromedriver
```

These are illustrative database identities and ports; use the owned test instance on the current machine. Set `DB_PASSWORD` and `APP_KEY` privately. MySQL must pass the native FK/test-database guard. `DB_URL` and `DB_SOCKET` must be empty. `APP_URL` must use HTTP with host `127.0.0.1` and a free explicit port1024–65535 other than9515. The runner also requires port9515 to be free and pins the driver URL to `http://127.0.0.1:9515`.

Install a matching pinned browser/ChromeDriver pair yourself; the B19 portable smoke was tested with Chrome Headless Shell and ChromeDriver153.0.8010.52. The runner checks executable files and converts paths to absolute realpaths before changing child working directories; it does not download binaries or enforce their version. Relative binary paths are resolved from the invoking working directory.

```sh
scripts/php.sh scripts/browser-isolated.php --env="$CRM_BROWSER_ENV_FILE" --label=local-b19-unique --group=crm-b19
```

`CRM_BROWSER_ENV_FILE` names the private file on this machine. Use a new label for every run. HTTP and PHPUnit share one private config snapshot and storage directory under `.runtime/browser-LABEL`; logs/JUnit use `backend/storage/logs/browser-LABEL-*`. Existing evidence is preserved. The runner does not change the development `.env` or download drivers.

Each HTTP/PHPUnit command runs in its own POSIX session with a live guardian. Cleanup verifies the guardian PID, session, process group and random ownership token, then signals only that group. Timeout, normal completion and parent interruption clean descendants, including a child that ignores TERM. If the outer runner is killed without executing `finally`, the guardian detects reparenting and terminates its own group. No process is selected by executable name or by port. A descendant that deliberately creates a different session, a machine failure, or an externally killed guardian is outside this cleanup guarantee.

The standalone process regression uses fake PHP children, no database, browser, HTTP socket or port9515:

```sh
scripts/php.sh scripts/tests/browser-process.php
```

It checks relative binary paths/exit propagation, timeout cleanup, descendants left after command completion, abrupt parent SIGKILL, refusal to signal altered ownership metadata, an unrelated live group, and missing prerequisite rejection.
