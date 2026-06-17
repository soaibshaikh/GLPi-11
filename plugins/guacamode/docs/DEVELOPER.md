# Guacamode — Developer Reference

> **Who this is for:** Anyone who wants to understand, modify, or extend this plugin.
> You do not need to know PHP beforehand. Every concept is explained from scratch.

---

## Table of Contents

1. [Before You Start — Core Concepts Explained](#1-before-you-start--core-concepts-explained)
2. [What Guacamode Does](#2-what-guacamode-does)
3. [Full Architecture Diagram](#3-full-architecture-diagram)
4. [Complete Request Flow — Click to Screen](#4-complete-request-flow--click-to-screen)
5. [File Map — Every File and Its Job](#5-file-map--every-file-and-its-job)
6. [File-by-File Deep Dive](#6-file-by-file-deep-dive)
   - [setup.php](#setupphp)
   - [hook.php](#hookphp)
   - [src/Config.php](#srcconfigphp)
   - [src/Connection.php](#srcconnectionphp)
   - [src/Profile.php](#srcprofilephp)
   - [ajax/get_token.php](#ajaxget_tokenphp)
   - [front/remoteaccess.php](#frontremoteaccessphp)
   - [front/remoteaccess.form.php](#frontremoteaccessformphp)
   - [front/connect.php](#frontconnectphp)
   - [front/config.php](#frontconfigphp)
   - [public/guacamode.css](#publicguacamodecss)
   - [public/guacamode.js](#publicguacamodejs)
7. [Change → Impact Reference Table](#7-change--impact-reference-table)
8. [Database Schema](#8-database-schema)
9. [How Passwords Are Protected](#9-how-passwords-are-protected)
10. [GLPI Plugin Concepts You Need to Know](#10-glpi-plugin-concepts-you-need-to-know)
11. [How to Add a New Connection Field](#11-how-to-add-a-new-connection-field--worked-example)
12. [RDP Audio Playback](#12-rdp-audio-playback)
13. [Changelog](#13-changelog)

---

## 1. Before You Start — Core Concepts Explained

### What is PHP?
PHP is the server-side programming language that GLPI is written in. When your browser requests a page like `/plugins/guacamode/front/remoteaccess.php`, the web server runs that PHP file and sends HTML back to your browser. You never see the PHP code — only its output.

A PHP **class** (e.g. `class Connection extends CommonDBTM`) is a blueprint for an object. Think of it like a template. You create an "instance" of a class when you need to work with one specific connection record.

A PHP **function** is a named block of code you can call by name. Functions that belong to a class are called **methods**.

The `$` prefix on PHP variable names is just syntax — `$id` means "variable named id."

### What is GLPI?
GLPI is an open-source IT asset and helpdesk management system. It has a plugin system that lets you add new features without touching GLPI's own code. Plugins live in the `plugins/` directory and follow a naming convention GLPI expects.

### What is Apache Guacamole?
Apache Guacamole is a separate web application — a **clientless remote desktop gateway**. It sits between your browser and the machine you want to connect to. The browser talks to Guacamole over WebSocket; Guacamole talks to the remote machine over RDP, SSH, VNC, or Telnet. You never need to install a remote-desktop client on your computer.

### How They Relate
Guacamode is the glue. It lives inside GLPI and uses Guacamole as the backend engine for all remote sessions. GLPI stores the connection details. Guacamole does the actual connecting.

---

## 2. What Guacamode Does

In plain English:

1. You create a "Remote Connection" record in GLPI (e.g. "Finance Server — RDP").
2. You click the **Screen** tab on that record, then **Connect**.
3. The plugin calls a PHP script in the background that:
   - Logs into Guacamole using the admin credentials you configured.
   - Registers (or updates) the connection in Guacamole via its REST API.
   - Returns a short-lived token to the browser.
4. The browser loads the official Guacamole JavaScript library from your Guacamole server.
5. The JavaScript opens a WebSocket to Guacamole and the remote screen appears inside GLPI.

There is also a "fullscreen" mode that opens a dedicated page (no GLPI chrome) in a new tab.

---

## 3. Full Architecture Diagram

```
┌──────────────────────────────────────────────────────────────────────────────┐
│  BROWSER (User's machine)                                                    │
│                                                                              │
│  ┌────────────────────────────────────────────────────────────────────────┐  │
│  │  GLPI Page — Tools > Remote Access > [Connection Record] > Screen tab  │  │
│  │                                                                        │  │
│  │  [Connect] button                                                      │  │
│  │       │                                                                │  │
│  │       │ HTTP GET (fetch/AJAX)                                          │  │
│  │       ▼                                                                │  │
│  │  ajax/get_token.php  ◄──────────────────────────────┐                 │  │
│  │                                                      │                 │  │
│  │  Receives: { auth_token, connection_id, datasource } │                 │  │
│  │       │                                              │                 │  │
│  │       │ loads guacamole-common-js/all.min.js         │                 │  │
│  │       │ (fetched directly from Guacamole server)     │                 │  │
│  │       ▼                                              │                 │  │
│  │  Guacamole.Client + Guacamole.WebSocketTunnel        │                 │  │
│  │       │                                              │                 │  │
│  │       │ WebSocket ──────────────────────────────────►│                 │  │
│  │       │                                              │                 │  │
│  │  <canvas> draws the remote screen ◄─────────────────┘                 │  │
│  └────────────────────────────────────────────────────────────────────────┘  │
└────────────────────────────────────────┬─────────────────────────────────────┘
                                         │
                        HTTP (server-side via cURL)
                                         │
┌────────────────────────────────────────▼─────────────────────────────────────┐
│  GLPI SERVER (172.16.195.171)                                                 │
│                                                                              │
│  ajax/get_token.php                                                          │
│    1. Checks GLPI session (user must be logged in with READ right)           │
│    2. Reads Connection record from MySQL/MariaDB                             │
│    3. Reads Guacamole server settings from glpi_configs table                │
│    4. POST /api/tokens → gets authToken from Guacamole                      │
│    5. POST or PUT /api/session/data/{ds}/connections → registers connection  │
│    6. Returns JSON: { auth_token, connection_id, datasource }               │
└────────────────────────────────────────┬─────────────────────────────────────┘
                                         │
                               HTTP REST API + WebSocket
                                         │
┌────────────────────────────────────────▼─────────────────────────────────────┐
│  GUACAMOLE SERVER (172.16.195.100:8080)                                      │
│                                                                              │
│  guacd daemon — speaks RDP, SSH, VNC, Telnet                                │
│  PostgreSQL database — stores connection definitions + users                 │
│                                                                              │
│  WebSocket endpoint:  /guacamole/websocket-tunnel                           │
│  REST API endpoint:   /guacamole/api/...                                    │
└────────────────────────────────────────┬─────────────────────────────────────┘
                                         │
                          RDP / SSH / VNC / Telnet
                                         │
┌────────────────────────────────────────▼─────────────────────────────────────┐
│  TARGET MACHINE (e.g. rahulwindows — RDP on port 3389)                       │
└──────────────────────────────────────────────────────────────────────────────┘
```

---

## 4. Complete Request Flow — Click to Screen

This is what happens in sequence the moment a user clicks **Connect**, numbered step by step.

```
Browser                        GLPI PHP                       Guacamole Server
   │                               │                                │
   │  1. User clicks [Connect]     │                                │
   │                               │                                │
   │── GET /ajax/get_token.php ───►│                                │
   │   ?connection_id=4            │                                │
   │   &width=1280&height=720      │                                │
   │                               │                                │
   │                               │ 2. Check: is user logged in?   │
   │                               │    Does user have READ right?  │
   │                               │    Load Connection row from DB │
   │                               │                                │
   │                               │── POST /api/tokens ───────────►│
   │                               │   username=guacadmin           │
   │                               │   password=guacadmin           │
   │                               │                                │
   │                               │◄── { authToken, dataSource } ──│
   │                               │                                │
   │                               │ 3. Build connection payload    │
   │                               │    (hostname, port, user, pw,  │
   │                               │     security settings, dims)   │
   │                               │                                │
   │                               │ 4a. First connect?             │
   │                               │── POST /api/session/data/      │
   │                               │   postgresql/connections ─────►│
   │                               │◄── { identifier: "7" } ────────│
   │                               │    (saves "7" to DB)           │
   │                               │                                │
   │                               │ 4b. Already connected before?  │
   │                               │── PUT /api/session/data/       │
   │                               │   postgresql/connections/7 ───►│
   │                               │◄── 204 No Content ─────────────│
   │                               │                                │
   │◄── JSON ──────────────────────│                                │
   │    { auth_token: "abc...",    │                                │
   │      connection_id: "7",      │                                │
   │      datasource: "postgresql"}│                                │
   │                               │                                │
   │ 5. Load guacamole-common-js ──────────────────────────────────►│
   │◄── all.min.js ────────────────────────────────────────────────│
   │                               │                                │
   │ 6. Open WebSocket ────────────────────────────────────────────►│
   │    /websocket-tunnel           │                                │
   │    ?token=abc...               │                                │
   │    &GUAC_DATA_SOURCE=postgresql│                                │
   │    &GUAC_ID=7                  │                                │
   │    &GUAC_TYPE=c                │                                │
   │                               │                                │
   │ 7. Guacamole server opens RDP/SSH/VNC/Telnet to target machine │
   │                               │                                │
   │◄══ Screen pixels stream ══════════════════════════════════════│
   │◄══ over WebSocket ════════════════════════════════════════════│
   │                               │                                │
   │ 8. Guacamole.Client draws pixels on <canvas> in GLPI page     │
   │                               │                                │
```

---

## 5. File Map — Every File and Its Job

```
plugins/guacamode/
│
├── setup.php              ← GLPI loads this on EVERY page. Boots the plugin.
├── hook.php               ← Runs only during Install / Uninstall.
│
├── src/                   ← PHP class files (PSR-4 autoloaded).
│   ├── Config.php         ← Settings form: Guacamole URL, credentials.
│   ├── Connection.php     ← The main object: connection record + viewer + form.
│   └── Profile.php        ← Adds Guacamode rights to GLPI's Profile admin page.
│
├── front/                 ← Pages the browser can navigate to directly.
│   ├── remoteaccess.php       ← List page: shows all connection records.
│   ├── remoteaccess.form.php  ← Form page: add/edit/delete a connection.
│   ├── connect.php            ← Fullscreen viewer (standalone, no GLPI nav).
│   └── config.php             ← Plugin config page (Guacamole server settings).
│
├── ajax/
│   └── get_token.php      ← Called by JS. Authenticates to Guacamole, returns token.
│
└── public/
    ├── guacamode.css      ← All plugin styles (viewer, toolbar, fullscreen page).
    └── guacamode.js       ← Global JS placeholder (currently empty).
```

---

## 6. File-by-File Deep Dive

---

### `setup.php`

**Loaded by:** GLPI on every single page request.

**Purpose:** Bootstrap — tells GLPI everything about the plugin: which classes exist, what menu to add, which CSS/JS to load, and whether the database is in a healthy state.

#### Functions

---

##### `plugin_init_guacamode(): void`

**Called:** Every page load, automatically by GLPI.

**What it does:**

| Line of code | What it achieves |
|---|---|
| `$PLUGIN_HOOKS['csrf_compliant']` | Declares the plugin supports GLPI's CSRF token protection. Required. |
| `Plugin::registerClass(Config::class, ['addtabon' => [\Config::class]])` | Tells GLPI: "My Config class should appear as a tab inside Setup > General." |
| `Plugin::registerClass(Connection::class)` | Registers the Connection class so GLPI's autoloader can find it. |
| `Plugin::registerClass(Profile::class, ['addtabon' => [\Profile::class]])` | Adds a "Remote Access" tab inside Administration > Profiles. |
| `$PLUGIN_HOOKS['menu_toadd']` | Adds "Remote Access" to the **Tools** top-level menu. |
| `$PLUGIN_HOOKS['config_page']` | Shows a "Configuration" link in the plugin list for admins. |
| `$PLUGIN_HOOKS[Hooks::ADD_CSS]` | Injects `guacamode.css` into every GLPI page. |
| `$PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]` | Injects `guacamode.js` into every GLPI page. |
| `guacamode_ensure_installed($DB)` | Safety net: if the DB table is missing, runs the installer automatically. |
| `guacamode_migrate($DB)` | Checks for missing columns and adds them (schema migrations). |

**Impact of changing this function:**
- Add a hook here to register new menu items, tabs on other GLPI objects, or additional CSS/JS files.
- Removing a `registerClass` call will break the tab that class provides.

---

##### `guacamode_migrate(DBmysql $DB): void`

**Called:** Every page load (but each `ALTER TABLE` only runs if the column is missing — it is a no-op on up-to-date installs).

**What it does:** Runs schema migrations for existing installations. When a new DB column is added in a plugin version, it is added here so existing installs are updated automatically without needing a reinstall.

**Current migrations:**
- v1.1.0: Adds `resolution` column.
- v1.1.1: Adds `font_size` column.

**Impact of changing this function:**
- Add a new `if (!$DB->fieldExists(...))` block here whenever you add a new column to the connections table. This ensures existing users get the column without reinstalling.

---

##### `guacamode_ensure_installed(DBmysql $DB): void`

**Called:** Every page load.

**What it does:** Checks if the plugin's database table and permission rows exist. If not (e.g. plugin files were copied manually without using the Install button), it runs the full installer. This is a safety net — it rarely triggers in normal use.

**Impact of changing this function:** Generally leave this alone unless you add a second database table.

---

##### `plugin_version_guacamode(): array`

**Called:** By GLPI's plugin manager.

**What it does:** Returns the plugin's name, version, author, and GLPI compatibility range.

**Impact of changing this function:**
- Update `PLUGIN_GUACAMODE_VERSION` (defined at the top of the file) when releasing a new version. **Current value: `'1.1.1'`** — bump to `'1.1.2'` to match the changelog.
- Update `PLUGIN_GUACAMODE_MIN_GLPI` / `PLUGIN_GUACAMODE_MAX_GLPI` if GLPI compatibility changes. **Current range:** `11.0.0` – `11.0.99`.

---

### `hook.php`

**Loaded by:** Called directly by `setup.php` via `include_once` when install/uninstall is needed.

**Purpose:** Creates and destroys the plugin's database resources.

#### Functions

---

##### `plugin_guacamode_install(): bool`

**Called:** When admin clicks Install in the plugin manager, or when `guacamode_ensure_installed()` detects missing resources.

**What it does step by step:**

1. **Creates the connections table** (`glpi_plugin_guacamode_connections`) if it does not exist. All columns are defined here.
2. **Deletes stale permission rows** from `glpi_profilerights` and **re-inserts them** for each GLPI profile:
   - `Super-Admin` and `Admin` → full CRUD rights.
   - `Technician` → READ only.
   - All others → 0 (no access).
3. **Seeds config defaults**: Writes empty placeholder values for the Guacamole URL, username, password, and datasource — but only if they are not already set (preserves existing values on re-install).

**Impact of changing this function:**
- **Add a new column:** Add it to the `CREATE TABLE` statement here, AND add a migration for it in `guacamode_migrate()` in `setup.php`.
- **Add a new config key:** Add it to the `Config::setConfigurationValues()` call here, and handle it in `src/Config.php`.
- **Change default permissions:** Edit the `if (in_array($name, ['Super-Admin', 'Admin']))` block.

---

##### `plugin_guacamode_uninstall(): bool`

**Called:** When admin clicks Uninstall in the plugin manager.

**What it does:**
1. Drops the `glpi_plugin_guacamode_connections` table.
2. Deletes all permission rows for this plugin.
3. Deletes all config values from `glpi_configs`.

**Warning:** Dropping the table is permanent. All connection records are lost.

**Impact of changing this function:** If you add a second table in install, drop it here too.

---

### `src/Config.php`

**Namespace:** `GlpiPlugin\Guacamode\Config`

**Extends:** `CommonDBTM` (but `$notable = true` — no own table, uses GLPI's `glpi_configs`)

**Purpose:** Manages plugin settings (Guacamole server URL, admin credentials, data source). Renders a settings tab inside Setup > General.

#### Functions

---

##### `getTabNameForItem(CommonGLPI $item, $withtemplate = 0)`

**Called:** By GLPI's tab rendering system.

**What it does:** Returns the tab label "Guacamode" with a plug icon when the item being viewed is the GLPI Config object. This is what makes the Guacamode tab appear inside Setup > General.

**Impact:** Change the icon (`ti ti-plug`) or label here.

---

##### `displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)`

**Called:** When the user clicks the Guacamode tab in Setup > General.

**What it does:** Creates a `Config` instance and calls `showConfigForm()`.

---

##### `showConfigForm(string $form_action = ''): bool`

**Called:** From `displayTabContentForItem()` and from `front/config.php`.

**What it does:** Renders the HTML settings form with these fields:
- Guacamole URL (text input)
- Admin Username (text input)
- Admin Password (password input — never pre-filled, shows "(stored)" placeholder if set)
- Data Source (dropdown: MySQL / PostgreSQL)

> **Default value inconsistency:** The form's Data Source dropdown falls back to `'mysql'` when no value is stored (`$cfg['guacamole_datasource'] ?? 'mysql'`), but `hook.php → plugin_guacamode_install()` seeds the default as `'postgresql'`. In practice, after install the stored value is `'postgresql'`, so the form shows PostgreSQL correctly. The `?? 'mysql'` fallback only activates on a fresh DB with no stored value — this is a latent inconsistency worth fixing if re-seeding or testing from scratch.

**Impact of changing this function:**
- **Add a new setting field:** Add the HTML input here AND add the key to `getGuacamoleSettings()` and handle it in `configUpdate()`.

---

##### `configUpdate(array $input): array`

**Called:** Automatically by GLPI when the config form is submitted (GLPI hooks into the Config save process when `config_class` and `config_context` are sent as hidden fields).

**What it does:**
- If the password field is not blank, encrypts it using GLPI's `GLPIKey` and stores the encrypted value.
- If the password field IS blank, keeps the existing encrypted value (so clearing the field does not wipe the password).

**Impact:** Add processing for any new sensitive config fields here (encryption, validation).

---

##### `getGuacamoleSettings(): array`

**Called:** From `ajax/get_token.php` and `src/Connection.php::showScreenTab()`.

**What it does:** Reads the stored config values from the database and returns them as an array:
```php
[
    'url'        => 'http://172.16.195.100:8080/guacamole',
    'username'   => 'guacadmin',
    'password'   => 'guacadmin',  // decrypted here
    'datasource' => 'postgresql',
]
```

**Impact:** This is what the token-fetch script reads to know where Guacamole is. If you add a new config key, add it to the returned array here.

---

### `src/Connection.php`

**Namespace:** `GlpiPlugin\Guacamode\Connection`

**Extends:** `CommonDBTM` (GLPI's base class for objects with a database table)

**This is the most important file.** It defines everything about a remote connection: the database record, the edit form, the embedded viewer, and the Guacamole payload.

#### Key Properties

| Property | Value | Meaning |
|---|---|---|
| `$rightname` | `'plugin_guacamode_connection'` | The permission key used throughout GLPI's rights system |
| `$dohistory` | `true` | GLPI logs all changes to the `glpi_logs` table |

#### Functions

---

##### `getTypeName($nb = 0)`, `getMenuName()`, `getIcon()`, `getMenuContent()`

**Purpose:** Provide GLPI with the display name, menu label, icons, and menu structure (search URL + add URL) for the Connection object.

**Two icons are in play — they are different:**

| Method | Returns | Where it appears |
|---|---|---|
| `getIcon()` | `'ti ti-plug'` | Record-level icon (e.g. list rows, breadcrumbs) |
| `getMenuContent()` | sets `$menu['icon'] = 'ti ti-device-desktop'` | Sidebar Tools menu entry |

`getMenuContent()` explicitly overrides the sidebar icon independently of `getIcon()`.

**Impact:** To change the sidebar menu icon, edit `getMenuContent()`. To change the record-level icon, edit `getIcon()`.

---

##### `getFormURL($full = true)` and `getSearchURL($full = true)`

**What they return:**
- `getFormURL()` → `/plugins/guacamode/front/remoteaccess.form.php`
- `getSearchURL()` → `/plugins/guacamode/front/remoteaccess.php`

**Impact:** These tell GLPI where to send users when clicking "Add" or viewing the list. Change these if you rename the front files.

---

##### `defineTabs($options = [])`

**Called:** When GLPI renders the tab bar for a Connection record.

**What it does:**
- Always adds the default "Remote Connection" tab (the edit form).
- If the record already has an ID (i.e. it has been saved), also adds the "Screen" tab and the GLPI "Log" tab.

**Impact:** The Screen tab is intentionally hidden on the creation form because you need a saved record before you can connect. Add more tabs here.

---

##### `getTabNameForItem(CommonGLPI $item, $withtemplate = 0)` and `displayTabContentForItem(...)`

**What they do:** When the item is a `Connection` instance, `getTabNameForItem` returns the "Screen" tab label (with an icon). `displayTabContentForItem` calls `showScreenTab()` to render its content.

---

##### `prepareInputForAdd($input)` and `prepareInputForUpdate($input)`

**Called:** Every time a connection is saved (on add or update).

**What they do:**
- **`prepareInputForAdd`**: Sets `resolution = 'auto'` as default for new records. Encrypts the password if provided.
- **`prepareInputForUpdate`**: Also sets `resolution = 'auto'`. If password field is blank (user did not type a new one), it removes it from the input so the existing encrypted value is kept. If a new password was typed, it encrypts it.

**Impact of changing these functions:** Add processing for any new fields here — defaults, encryption of sensitive data, or converting empty strings to null for integer columns.

---

##### `showForm($ID, array $options = [])`

**Called:** When the user opens a connection record (the edit/create form).

**What it does:** Renders the HTML form with all the input fields:
- Name (required)
- Protocol (dropdown: SSH, RDP, VNC, Telnet)
- Hostname / IP (required)
- Port (auto-filled by JS when protocol changes)
- Username
- Password
- Domain (RDP only — shown/hidden by JS)
- Font Size (SSH/Telnet only)
- Comment

Also outputs a small `<script>` block that:
- Auto-fills the Port field when Protocol changes (`guacamodeUpdatePort()`).
- Shows/hides the Domain row depending on whether RDP is selected.

**Impact of changing this function:** Add new form fields here. Always pair with a matching column in the DB (via `hook.php` and a migration in `setup.php`) and processing in `prepareInputForAdd/Update()`.

---

##### `showScreenTab(): void`  ← **The viewer — most complex function**

**Called:** When the user clicks the "Screen" tab on a saved connection record.

**What it does (PHP part):**
1. Reads the Guacamole URL from config. Shows a warning if not configured.
2. Emits the HTML for the toolbar (connection name badge, status badge, Connect/Disconnect buttons, fullscreen link).
3. Emits the HTML for the viewer area (`#gm-display`, `#gm-placeholder`, `#gm-error`).
4. Emits a large inline `<script>` block that drives the entire Guacamole client.

**What the emitted JavaScript does:**

| JS function / variable | Role |
|---|---|
| `CONNECTION_ID`, `AJAX_URL`, `GUAC_URL`, `WS_URL` | Constants injected by PHP into the JS. |
| `SESSION_KEY` | A key in `sessionStorage` that records whether a session was active — used for auto-reconnect on F5. |
| `startConnect()` | Called when Connect is clicked. If a client already exists, disconnects it first then calls `doConnect()`. |
| `doConnect()` | Reads viewer dimensions, calls `get_token.php` via `fetch()`, then calls `loadAndConnect()`. |
| `loadAndConnect(authToken, guacId, datasource)` | If `Guacamole` JS is not loaded yet, injects the `<script>` tag to load it from the Guacamole server. Then calls `startGuac()`. |
| `startGuac(authToken, guacId, datasource)` | Creates `Guacamole.Client`, attaches its canvas, wires up mouse, keyboard, clipboard, and resize handlers. |
| `cleanupListeners()` | Removes keyboard, paste, and resize event listeners from the previous session to prevent double-firing on reconnect. |
| `clearDisplay()` | Wipes `#gm-display` innerHTML so the stale canvas does not show after disconnect. |
| `resizeDisplay()` | Sends `client.sendSize(w, h)` to tell Guacamole to resize the remote canvas to fill the viewer. Scales the canvas with `display.scale()`. Retried on multiple timeouts to handle the race condition between connect and the first resize event. |

**Impact of changing this function:**
- Change the toolbar buttons or layout → edit the `echo` statements that build the toolbar HTML.
- Add a new button (e.g. Send Ctrl+Alt+Del) → add a button in the HTML section and a corresponding JS handler.
- Change viewer sizing / scaling → edit `resizeDisplay()`.
- Change audio support → see [Section 12](#12-rdp-audio-playback).

---

##### `getGuacamoleConnectionPayload(): array`  ← **Critical — defines what Guacamole receives**

**Called:** From `ajax/get_token.php` when creating or updating a connection in Guacamole.

**What it does:** Builds the JSON payload that tells Guacamole how to connect to the target machine.

**Full payload structure:**
```php
[
    'parentIdentifier' => 'ROOT',   // connection lives at the top level in Guacamole
    'name'             => 'Finance Server',
    'protocol'         => 'rdp',
    'parameters'       => [
        'hostname'       => '10.0.0.5',
        'port'           => '3389',
        'username'       => 'admin',
        'password'       => 'plaintext-decrypted-here',

        // RDP-only parameters:
        'ignore-cert'    => 'true',        // accept self-signed certs
        'resize-method'  => 'display-update',
        'security'       => 'any',
        'domain'         => 'CORP',        // if domain field is set

        // SSH/Telnet-only parameters:
        'color-scheme'   => 'gray-black',
        'font-size'      => '14',

        // Dimensions (added by get_token.php, not here):
        // 'width'  => '1280',
        // 'height' => '720',
    ],
    'attributes' => [
        'max-connections'          => '',
        'max-connections-per-user' => '',
    ],
]
```

**Impact — this is the single most important function for connection behavior:**

| Change | Effect |
|---|---|
| Change `'enable-audio' => 'true'` inside the RDP block | Controls RDP audio redirection; frontend audio formats/handler are also required (see Section 12) |
| Add `'enable-drive' => 'true'` and `'drive-path' => '/tmp'` in the RDP block | Enables file transfer via shared drive |
| Change `'security'` from `'any'` to `'rdp'` or `'tls'` | Forces a specific RDP security protocol |
| Change `'color-scheme'` for SSH | Changes terminal colours |
| Add `'typescript-path'` | Enables session recording to a file |
| Change `'ignore-cert'` to `'false'` | Guacamole will reject self-signed RDP certificates |

---

##### `rawSearchOptions(): array`

**Called:** By GLPI's search engine to build the list view and filters.

**What it does:** Declares which columns from the database table are searchable and displayable in the list view.

**Impact:** Add a new entry here to make a new DB column appear as a column in the list and as a search filter. Each entry needs a unique `id` number.

---

##### Static helper methods

| Method | Returns | Used by |
|---|---|---|
| `getProtocols()` | `['ssh' => 'SSH', 'rdp' => 'RDP ...', ...]` | `showForm()` dropdown |
| `getDefaultPort(string $protocol)` | `int` | Form default port, JS auto-fill data |
| `getDefaultPorts()` | `['ssh' => 22, 'rdp' => 3389, ...]` | Injected into JS in `showForm()` |
| `getResolutions()` | `['auto' => 'Auto ...', '1920x1080' => '...']` | Previously used by form dropdown (currently resolution is fixed to 'auto') |
| `getFontSizes()` | `[10 => '10 pt', ..., 24 => '24 pt']` | `showForm()` font size dropdown |

**Impact:** Add a new protocol to `getProtocols()` and `getDefaultPorts()` — it will appear in the form dropdown and get a default port. Also add it to the `if (in_array($protocol, ['ssh', 'telnet'], true))` check in `getGuacamoleConnectionPayload()` if needed.

---

### `src/Profile.php`

**Namespace:** `GlpiPlugin\Guacamode\Profile`

**Extends:** GLPI's `\Profile`

**Purpose:** Adds a "Remote Access" tab to the GLPI Profile admin page so admins can grant or revoke Guacamode rights per profile.

#### Functions

---

##### `getTabNameForItem(...)` and `displayTabContentForItem(...)`

Standard GLPI tab system. When viewing a Profile in Administration → Profiles, these add and populate the "Remote Access" tab.

---

##### `showFormGuacamode(int $profiles_id): void`

**Called:** When the Remote Access tab is clicked in a Profile.

**What it does:** Renders a rights matrix (checkboxes for READ / WRITE / CREATE / DELETE / PURGE) for the `plugin_guacamode_connection` right. Changes are saved when the admin submits the form.

**Impact:** If you add a second `$rightname` to the plugin, add it as a second entry in the array passed to `displayRightsChoiceMatrix()`.

---

### `ajax/get_token.php`

**Loaded by:** Browser JavaScript via `fetch()`.

**This file has no class — it is a procedural script.** It runs top-to-bottom when called.

**Purpose:** Server-side bridge between the browser and Guacamole's REST API. The browser cannot call Guacamole directly for token generation because the Guacamole admin password must never leave the server.

#### Execution flow (top-to-bottom):

```
1. include GLPI bootstrap (inc/includes.php)
2. Session::checkLoginUser()   — reject if not logged in
3. Session::checkRight(...)    — reject if no READ right
4. Read ?connection_id from GET params
5. Load Connection record from DB  (Connection::getFromDB)
6. Config::getGuacamoleSettings()  — get Guacamole URL + credentials
7. guacamode_curl_post('/api/tokens', ...)  — authenticate to Guacamole
8. Extract authToken and dataSource from response
9. Connection::getGuacamoleConnectionPayload()  — build the params JSON
10. If viewer width/height sent as GET params → inject into payload
11a. If no guac_connection_id stored:
     → guacamode_create_or_find(...)  — POST to create, or find existing by name
     → connection->update(['guac_connection_id' => ...])  — save ID to DB
11b. If guac_connection_id already stored:
     → guacamode_curl_put('/connections/{id}', ...)  — update settings
     → If that fails (stale ID): clear it and call guacamode_create_or_find again
12. echo JSON: { auth_token, connection_id, datasource }
```

#### Helper functions

---

##### `guacamode_create_or_find(url, datasource, token, payload, name): ?string`

**What it does:**
1. Tries to `POST` to `/api/session/data/{datasource}/connections` to create a new connection.
2. If Guacamole responds "already exists", calls `guacamode_find_by_name()` to locate the existing connection and then `PUT`s the updated settings onto it.
3. Returns the Guacamole connection identifier (a string like `"7"`) or `null` on failure.

---

##### `guacamode_find_by_name(url, datasource, token, name): ?string`

**What it does:** Fetches the full list of Guacamole connections and returns the identifier of the one whose `name` matches.

---

##### `guacamode_curl_get(url)`, `guacamode_curl_post(url, body, headers)`, `guacamode_curl_put(url, body, headers)`

**What they do:** Thin wrappers around PHP's cURL. Each returns `['body' => string, 'http_code' => int]` or `false` on network failure.

`SSL_VERIFYPEER = false` is intentional — Guacamole is typically on a private network and may use a self-signed certificate.

**Impact:** Add `guacamode_curl_delete()` here if you ever need to delete connections from Guacamole via the API.

---

### `front/remoteaccess.php`

**URL:** `/plugins/guacamode/front/remoteaccess.php`

**Purpose:** The list/search page. Shows all connection records in a searchable table.

**What it does:**
1. Checks if the user has READ right. If not, shows "Access denied."
2. Calls `Html::header(...)` to render the GLPI page chrome.
3. Calls `Search::show(Connection::class)` — GLPI's built-in search engine renders the table using the columns defined in `rawSearchOptions()`.
4. Calls `Html::footer()`.

**Impact:** Almost no custom code here. To add content above or below the list, add it between `Html::header()` and `Search::show()` (or after it).

---

### `front/remoteaccess.form.php`

**URL:** `/plugins/guacamode/front/remoteaccess.form.php`

**Purpose:** Handles all CRUD actions (add, update, delete, purge) and displays the single-record form.

**What it does on POST:**
```
$_POST['add']    → $connection->add($_POST) → redirect to form with new ID
$_POST['update'] → $connection->update($_POST) → redirect back
$_POST['delete'] → $connection->delete($_POST) → redirect to list
$_POST['purge']  → $connection->delete($_POST, true) → redirect to list
```

On GET (no POST action), calls `$connection->display($_GET)` which renders the full form with tabs using GLPI's standard mechanism.

**Impact:** Add pre/post-save custom logic here (e.g. syncing something after every save).

---

### `front/connect.php`

**URL:** `/plugins/guacamode/front/connect.php?id={connection_id}`

**Purpose:** Fullscreen viewer page. Opens in a new browser tab with no GLPI navigation. The entire page is the remote desktop.

**Structure:**
- A toolbar at the top: connection name, protocol badge, status badge, Fullscreen button, Disconnect button.
- The rest of the page is the `#guacamode-display-wrapper` where the Guacamole canvas is injected.

**What the JavaScript does:** Same pattern as `showScreenTab()` but simpler (no reconnect-on-F5, no placeholder). Notable additions:
- Passes `GUAC_WIDTH`, `GUAC_HEIGHT`, `GUAC_DPI=96` in the WebSocket connection params for better initial resolution.
- Has a Fullscreen button that calls `requestFullscreen()` on the page container.
- Touch support via `Guacamole.Mouse.TouchDevice`.

**Impact:** Change the toolbar design, add keyboard shortcut bars, or add a chat panel here without affecting the embedded tab viewer.

---

### `front/config.php`

**URL:** `/plugins/guacamode/front/config.php`

**Purpose:** Standalone config page. Also reachable from the Plugin Manager. Delegates all rendering to `Config::showConfigForm()`.

**Handles POST:** If `$_POST['update']` is set, calls GLPI's `Config::update()` with the posted values. Redirects back to itself after saving.

**Why the custom URL:** GLPI's normal form action would resolve to `index.php` under some URL rewriting configurations, which would trigger GLPI's inventory listener. The explicit URL avoids that.

---

### `public/guacamode.css`

**Injected into:** Every GLPI page (via the `ADD_CSS` hook in `setup.php`).

**What it styles:**

| Selector | What it affects |
|---|---|
| `.guacamode-screen-bar` | The toolbar inside the Screen tab (dark background, flex layout) |
| `.guacamode-viewer` | The container div that holds the Guacamole canvas inside the tab (`height: calc(100vh - 260px)`) |
| `#gm-display` | Positioned absolutely inside the viewer; holds the Guacamole `<canvas>` |
| `.guacamode-placeholder` | The "click Connect" message shown before a session starts |
| `#guacamode-connect-page` | The root div of the fullscreen page (`connect.php`) |
| `#guacamode-display-wrapper` | The canvas area in the fullscreen page |

**Impact:** Adjust viewer height, toolbar colours, or placeholder appearance here.

---

### `public/guacamode.js`

**Injected into:** Every GLPI page.

**Current content:** A single comment line — the file is a placeholder. Port auto-fill and domain row show/hide are inlined in `Connection::showForm()`. The Screen tab JavaScript is inlined in `Connection::showScreenTab()`.

**Impact:** Add globally shared utility JS here (e.g. a helper that multiple front/ pages could use).

---

## 7. Change → Impact Reference Table

Use this table when you want to make a specific change and need to know which files to touch.

| What you want to change | Files to edit | Functions to modify |
|---|---|---|
| Add a new connection field (e.g. "SSH private key") | `hook.php`, `setup.php`, `src/Connection.php` | `plugin_guacamode_install()` (add column to CREATE TABLE), `guacamode_migrate()` (add ALTER TABLE), `showForm()` (add HTML input), `prepareInputForAdd/Update()` (encrypt if sensitive), `getGuacamoleConnectionPayload()` (pass to Guacamole), `rawSearchOptions()` (make searchable) |
| Change what Guacamole receives for RDP connections | `src/Connection.php` | `getGuacamoleConnectionPayload()` — RDP block |
| Enable/adjust RDP audio | `src/Connection.php`, `front/connect.php` | Backend must set `'enable-audio' => 'true'`; frontend must advertise `GUAC_AUDIO` and handle `client.onaudio` |
| Add a toolbar button in the embedded viewer | `src/Connection.php` | `showScreenTab()` — toolbar HTML and JS handler |
| Add a toolbar button in fullscreen mode | `front/connect.php` | HTML toolbar section + JS event listener |
| Add a new plugin setting | `src/Config.php`, `hook.php` | `showConfigForm()` (add field), `configUpdate()` (process it), `getGuacamoleSettings()` (return it), `plugin_guacamode_install()` (seed default) |
| Change the viewer height | `public/guacamode.css` | `.guacamode-viewer { height: ... }` |
| Add a new supported protocol | `src/Connection.php` | `getProtocols()`, `getDefaultPort()`, `getDefaultPorts()`, `getGuacamoleConnectionPayload()` (add protocol-specific params block) |
| Change which profiles get rights on install | `hook.php` | `plugin_guacamode_install()` — the `foreach` over profiles |
| Change the sidebar menu icon | `src/Connection.php` | `getMenuContent()` — sets `$menu['icon']` directly (currently `ti ti-device-desktop`) |
| Change the record-level icon | `src/Connection.php` | `getIcon()` (currently `ti ti-plug`) |
| Change the menu location (Tools → elsewhere) | `setup.php` | `$PLUGIN_HOOKS['menu_toadd']['guacamode']` |
| Add the plugin's tab to another GLPI object | `setup.php`, create new class in `src/` | `Plugin::registerClass()` with `addtabon`, implement `getTabNameForItem()` and `displayTabContentForItem()` |
| Change auto-resize timing | `src/Connection.php` | `showScreenTab()` — the three `setTimeout(resizeDisplay, ...)` calls |
| Make the Guacamole connection use a specific screen size | `ajax/get_token.php` | The block that reads `$_GET['width']` and `$_GET['height']` and injects them into `$payload['parameters']` |
| Change the GLPI version compatibility window | `setup.php` | `PLUGIN_GUACAMODE_MIN_GLPI` and `PLUGIN_GUACAMODE_MAX_GLPI` constants |
| Change the plugin version number | `setup.php` | `PLUGIN_GUACAMODE_VERSION` constant |

---

## 8. Database Schema

### Table: `glpi_plugin_guacamode_connections`

Created by `hook.php → plugin_guacamode_install()`.

| Column | Type | Default | Description |
|---|---|---|---|
| `id` | INT UNSIGNED | AUTO_INCREMENT | Primary key. GLPI uses this as the record identifier. |
| `name` | VARCHAR(255) | NULL | Friendly display name (e.g. "Finance Server"). Required. |
| `comment` | TEXT | NULL | Free-text notes. Not sent to Guacamole. |
| `protocol` | VARCHAR(20) | `'ssh'` | One of: `ssh`, `rdp`, `vnc`, `telnet`. |
| `hostname` | VARCHAR(255) | NULL | IP address or DNS hostname of the target machine. |
| `port` | INT | NULL | Port number. NULL means "use Guacamole's default for the protocol." |
| `username` | VARCHAR(255) | NULL | Login username for the remote machine. |
| `password` | VARCHAR(255) | NULL | **AES-256 encrypted** via GLPI's `GLPIKey`. Never plain text. |
| `domain` | VARCHAR(255) | NULL | Windows Active Directory domain. Sent to Guacamole only for RDP. |
| `resolution` | VARCHAR(20) | `'auto'` | `'auto'` or a fixed preset like `'1920x1080'`. Currently always `'auto'`. |
| `font_size` | TINYINT UNSIGNED | `14` | Terminal font size in points. Used for SSH and Telnet only. |
| `guac_connection_id` | VARCHAR(64) | NULL | The identifier Guacamole assigned to this connection. Stored so it can be reused without creating duplicates. |
| `is_deleted` | TINYINT | `0` | Soft-delete flag. `1` = deleted but recoverable. GLPI standard. |
| `entities_id` | INT UNSIGNED | `0` | Which GLPI entity owns this record. |
| `is_recursive` | TINYINT | `0` | `1` = child entities can see this record. |
| `date_creation` | TIMESTAMP | NULL | Set automatically on insert. |
| `date_mod` | TIMESTAMP | NULL | Updated automatically on save. |

### Plugin Config (in `glpi_configs`)

Stored under `context = 'plugin:Guacamode'`:

| Key | What it holds |
|---|---|
| `guacamole_url` | Guacamole server base URL, e.g. `http://172.16.195.100:8080/guacamole` |
| `guacamole_username` | Guacamole admin username |
| `guacamole_password` | Guacamole admin password — **AES-256 encrypted** |
| `guacamole_datasource` | `'postgresql'` or `'mysql'` |

---

## 9. How Passwords Are Protected

### Stored passwords (connection records)

When a user saves a connection with a password, the save flow is:

```
Browser (plain text password in form field)
    │
    ▼ HTTP POST (HTTPS in production)
remoteaccess.form.php
    │
    ▼ $connection->add($_POST) or update($_POST)
Connection::prepareInputForAdd / prepareInputForUpdate
    │
    ▼ (new GLPIKey())->encrypt($password)
       Uses AES-256-CBC with key from /var/www/html/glpiLAB/config/glpicrypt.key
    │
    ▼ Encrypted value stored in `password` column
```

When the password is needed for connecting:

```
Connection::getGuacamoleConnectionPayload()
    │
    ▼ (new GLPIKey())->decrypt($this->fields['password'])
    │
    ▼ Plain text password included in the JSON payload
    │  sent to Guacamole via server-side cURL (never to browser)
```

### Guacamole admin password

The Guacamole admin password (stored in plugin config) goes through the same encryption. It is read only in `Config::getGuacamoleSettings()`, which is called only from `ajax/get_token.php` — server-side. The browser never receives it.

### What the browser receives

The browser only receives:
- A short-lived `authToken` from Guacamole (valid for the duration of the WebSocket session).
- The Guacamole connection identifier (a small integer like `"7"`).
- The datasource name (`"postgresql"`).

No passwords, encrypted or plain text, ever reach the browser.

---

## 10. GLPI Plugin Concepts You Need to Know

### `CommonDBTM`
The base class for any GLPI object that has its own database table. Provides:
- `add()`, `update()`, `delete()`, `getFromDB()` — database operations.
- `showFormHeader()`, `showFormButtons()` — renders consistent GLPI form chrome.
- Entity filtering (records belong to a GLPI entity/organisation).
- Soft-delete via `is_deleted`.

### Tab System
GLPI renders multi-tab record pages. To participate, a class must implement:
- `getTabNameForItem($item)` — return the tab label string.
- `displayTabContentForItem($item, $tabnum, $withtemplate)` — render the tab content.
- Register the class with `addtabon` in `Plugin::registerClass()` if the tab appears on another object (like how `Config` adds a tab to GLPI's `\Config`).

### GLPI Hooks (`$PLUGIN_HOOKS`)
An array used in `setup.php` to tell GLPI about the plugin's integrations. The keys are constants like `Hooks::ADD_CSS`, and the values are what GLPI should do (e.g. inject a CSS file).

### Profile Rights
Every action in GLPI is controlled by a "right" — a named permission. Users get rights through their Profile. The right name for this plugin is `plugin_guacamode_connection`. Rights are bitmasks: READ=1, UPDATE=2, CREATE=4, DELETE=8, PURGE=16, ALLSTANDARDRIGHT=31.

### PSR-4 Autoloading
Class files in `src/` are autoloaded by GLPI according to the PSR-4 standard. `GlpiPlugin\Guacamode\Connection` maps to `src/Connection.php`. You never need to manually `require` these files — GLPI does it automatically when the class is first used.

---

## 11. How to Add a New Connection Field — Worked Example

**Goal:** Add a `'timeout'` field (integer, seconds) to the connection form that gets sent to Guacamole as `'timeout'`.

### Step 1 — Add the column to the database schema (`hook.php`)

In `plugin_guacamode_install()`, add `timeout` to the `CREATE TABLE` statement:
```php
`timeout` smallint unsigned NOT NULL DEFAULT '30',
```

### Step 2 — Add a migration for existing installs (`setup.php`)

In `guacamode_migrate()`, add:
```php
if (!$DB->fieldExists('glpi_plugin_guacamode_connections', 'timeout')) {
    $DB->doQuery("ALTER TABLE `glpi_plugin_guacamode_connections`
        ADD COLUMN `timeout` smallint unsigned NOT NULL DEFAULT '30' AFTER `font_size`");
}
```

### Step 3 — Add the form field (`src/Connection.php → showForm()`)

Anywhere inside `showForm()`, add a new table row:
```php
echo "<tr class='tab_bg_1'>";
echo "<td>" . __('Timeout (seconds)', 'guacamode') . "</td><td>";
echo Html::input('timeout', [
    'type'  => 'number',
    'value' => $this->fields['timeout'] ?? 30,
    'class' => 'form-control',
]);
echo "</td><td colspan='2'></td></tr>";
```

### Step 4 — Pass it to Guacamole (`src/Connection.php → getGuacamoleConnectionPayload()`)

In the `$params` array:
```php
$timeout = (int) ($this->fields['timeout'] ?? 30);
if ($timeout > 0) $params['timeout'] = (string) $timeout;
```

### Step 5 — Make it searchable (optional, `src/Connection.php → rawSearchOptions()`)

```php
$tab[] = ['id' => '10', 'table' => $this->getTable(), 'field' => 'timeout',
    'name' => __('Timeout', 'guacamode'), 'datatype' => 'integer'];
```

That is everything needed. No other files require changes for a simple integer field.

---

## 12. RDP Audio Playback

> **Important:** RDP audio is only available in the **fullscreen viewer** (`front/connect.php`, opened via the maximize icon). The **embedded Screen tab** (`showScreenTab()` inside `src/Connection.php`) does **not** include the `GUAC_AUDIO` tunnel parameters or the `client.onaudio` handler. If a user reports no audio in the embedded tab, this is expected — they must use the fullscreen tab for audio.

RDP audio depends on three layers working together: the GLPI/Guacamode connection payload, the browser-side Guacamole client, and the external Guacamole/Windows environment.

### Layer 1 — Backend RDP Connection Parameters

`src/Connection.php`, function `getGuacamoleConnectionPayload()`, enables audio for RDP connections:

```php
if ($protocol === 'rdp') {
    $params['ignore-cert']   = 'true';
    $params['resize-method'] = 'display-update';
    $params['security']      = 'any';
    $params['enable-audio']  = 'true';
    $domain = $this->fields['domain'] ?? '';
    if ($domain !== '') $params['domain'] = $domain;
}
```

Without `enable-audio`, guacd will not open the RDP audio virtual channel.

### Layer 2 — Browser-Side Guacamole Audio Support

`front/connect.php` must advertise audio formats in the tunnel connect parameters:

```js
'GUAC_AUDIO=' + encodeURIComponent('audio/L8'),
'GUAC_AUDIO=' + encodeURIComponent('audio/L16')
```

It must also attach an audio stream handler after creating the Guacamole client:

```js
client.onaudio = function (stream, mimetype) {
    var player = Guacamole.AudioPlayer.getInstance(stream, mimetype);
    if (player) {
        return player;
    }
    stream.sendAck('Unsupported audio mimetype', Guacamole.Status.Code.UNSUPPORTED);
    return null;
};
```

If either the `GUAC_AUDIO` parameters or `client.onaudio` handler is missing, RDP may be configured for audio but the browser will not play incoming audio streams.

### Layer 3 — Guacamole Server and Target Windows Settings

The Guacamole server/guacd installation must include audio support/codecs. Package and Docker builds vary, so check guacd logs if audio still fails.

The Windows target must also allow audio redirection:
- Open `gpedit.msc` -> Computer Configuration -> Administrative Templates -> Windows Components -> Remote Desktop Services -> Remote Desktop Session Host -> Device and Resource Redirection.
- Ensure "Allow audio and video playback redirection" is **Not Configured** or **Enabled**.

### Layer 4 — Browser Autoplay and Local Audio

Modern browsers may block audio until the user interacts with the page. If RDP audio is silent after connection, click once inside the remote desktop and test again. Also check the local browser tab mute state, OS volume mixer, and output device.

### Summary

| # | Problem | Where to fix |
|---|---|---|
| 1 | RDP audio channel not enabled | `src/Connection.php -> getGuacamoleConnectionPayload()` |
| 2 | Browser does not advertise/play audio | `front/connect.php -> GUAC_AUDIO` params and `client.onaudio` |
| 3 | guacd lacks audio support/codecs | Guacamole server setup/logs |
| 4 | Windows blocks audio redirection | Windows Group Policy on the target machine |
| 5 | Browser blocks playback | Click inside session; check tab/OS audio settings |

---

## 13. Changelog

### v1.1.2 — 2026-06-16

> **Note:** The features below are implemented in the codebase, but `PLUGIN_GUACAMODE_VERSION` in `setup.php` still reads `'1.1.1'` and was not bumped. Update that constant to `'1.1.2'` before publishing this version so GLPI's plugin manager displays the correct version.

**Fix:** Fullscreen/new-tab sessions now render in a standalone full-window page instead of inside the normal GLPI header/breadcrumb layout. The browser passes initial `GUAC_WIDTH`/`GUAC_HEIGHT` values and keeps sending resize updates when the window or fullscreen state changes.

**Fix:** RDP audio playback is enabled end-to-end in the fullscreen viewer (`front/connect.php`). The RDP payload sends `enable-audio`, and `front/connect.php` advertises `GUAC_AUDIO` formats plus a `client.onaudio` handler so browser playback can receive Guacamole audio streams. The embedded Screen tab viewer does not include audio support.

### v1.1.1 — 2026-06-15

**Fix:** SSH/Telnet terminal resized to only ~55% of viewer width on first connect. The first `sendSize()` call fires before the Guacamole client reaches CONNECTED state and is silently dropped. The old guard (`lastSendW/H`) then prevented the retry. Fixed by replacing the guard with a display-vs-viewer size comparison: `sendSize` retries whenever the remote canvas size differs from the viewer by more than 5 px.

**New:** Configurable terminal font size (10–24 pt, default 14 pt). Stored in new `font_size` column, sent as Guacamole `font-size` parameter for SSH/Telnet.

**Schema:** `font_size TINYINT UNSIGNED DEFAULT 14` added. Auto-migrated on first page load.

---

### v1.1.0 — 2026-06-15

Five bugs fixed:

| # | Bug | Fix |
|---|---|---|
| 1 | Stale canvas remained visible after disconnect | `clearDisplay()` called on manual disconnect, remote close, and connection error |
| 2 | Session opened at a small, fixed size | Resolution dropdown added; viewer pixel dimensions sent to `get_token.php` and injected into Guacamole payload |
| 3 | Keypresses doubled on reconnect | `gmKeyboard`, `gmPasteHandler`, `gmResizeHandler` tracked at module scope; `cleanupListeners()` removes all before each new session |
| 4 | Typing in GLPI search box sent keys to remote | `onkeydown`/`onkeyup` skip events when `document.activeElement` is an INPUT/TEXTAREA/SELECT/contenteditable |
| 5 | Refreshing the page dropped the session | `sessionStorage` flag written on connect, read on page load to auto-reconnect; cleared on manual Disconnect |

**Schema:** `resolution VARCHAR(20) DEFAULT 'auto'` added. Auto-migrated on first page load.

---

### v1.0.0 — Initial release
