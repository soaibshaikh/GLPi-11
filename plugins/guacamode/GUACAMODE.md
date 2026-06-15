# Guacamode — Plugin Documentation

> **Audience:** Anyone — no prior technical knowledge required.
> Skip to any section using the table of contents below.

---

## Table of Contents

1. [What Is This Plugin?](#1-what-is-this-plugin)
2. [The Problem It Solves](#2-the-problem-it-solves)
3. [The Two Systems Involved](#3-the-two-systems-involved)
4. [How They Work Together — The Big Picture](#4-how-they-work-together--the-big-picture)
5. [What You Can Do With Guacamode](#5-what-you-can-do-with-guacamode)
6. [Supported Protocols](#6-supported-protocols)
7. [Step-by-Step: How a Remote Session Actually Works](#7-step-by-step-how-a-remote-session-actually-works)
8. [File Structure — What Each File Does](#8-file-structure--what-each-file-does)
9. [The Database](#9-the-database)
10. [Security — Passwords and Credentials](#10-security--passwords-and-credentials)
11. [Configuration Reference](#11-configuration-reference)
12. [Installation and Uninstallation](#12-installation-and-uninstallation)
13. [Permissions and Access Control](#13-permissions-and-access-control)
14. [Technical Deep-Dive (for developers)](#14-technical-deep-dive-for-developers)
15. [Known Behaviours and Gotchas](#15-known-behaviours-and-gotchas)
16. [Glossary](#16-glossary)

---

## 1. What Is This Plugin?

**Guacamode** is a GLPI plugin that lets you open a live remote desktop or terminal session to any computer — right inside your browser, without installing any additional software on your own machine.

Think of it like this:

> You are sitting at your desk. There is a server in a data centre 500 km away.
> Normally you would need a special programme (like Remote Desktop, PuTTY, or VNC Viewer) installed on your computer to connect to it.
> With Guacamode, you just open GLPI in your browser, find the connection record, click **Connect**, and the server's screen appears in the same browser tab.

---

## 2. The Problem It Solves

IT teams that use GLPI already have a list of every computer, server, switch, and device in their organisation. When something needs fixing, the technician has to:

1. Find the device in GLPI.
2. Open a separate application (RDP client, SSH client, VNC viewer…).
3. Type in the IP address, username, and password from memory or a notes file.
4. Connect and do the work.
5. Go back to GLPI to document what was done.

This is slow and error-prone. Guacamode removes steps 2–4 by embedding the remote session directly inside GLPI. All connection details are stored once; the technician just clicks **Connect**.

---

## 3. The Two Systems Involved

### GLPI
GLPI (Gestionnaire Libre de Parc Informatique) is an open-source IT asset and helpdesk management system. It tracks hardware, software, users, tickets, and much more. Guacamode is installed inside GLPI as a plugin — it adds a new section to the menu and stores its data in GLPI's database.

### Apache Guacamole
Apache Guacamole is a separate open-source application called a **clientless remote desktop gateway**. "Clientless" means the end user needs nothing installed — only a browser. Guacamole sits on a server and translates browser WebSocket connections into actual RDP, SSH, VNC, or Telnet sessions to target machines.

```
Your Browser
     │
     │  (HTTPS / WebSocket)
     ▼
Guacamole Server  ──── (RDP / SSH / VNC / Telnet) ───▶  Target Machine
```

Guacamode connects these two worlds. GLPI holds the connection records and the UI; Guacamole does the actual remote desktop work.

---

## 4. How They Work Together — The Big Picture

```
┌──────────────────────────────────────────────────────────────┐
│                         GLPI (Browser)                       │
│                                                              │
│   Tools > Remote Access > [Connection Record]                │
│                                                              │
│   ┌──────────────────┐   ┌──────────────────────────────┐   │
│   │  Tab: Connection │   │  Tab: Screen                 │   │
│   │  (all settings)  │   │  ┌──────────────────────┐   │   │
│   │                  │   │  │  Live remote desktop  │   │   │
│   │  Name            │   │  │  rendered here        │   │   │
│   │  Protocol: RDP   │   │  │  inside the browser   │   │   │
│   │  Host: 10.0.0.5  │   │  └──────────────────────┘   │   │
│   │  Username: admin │   │  [Connect] [Disconnect]      │   │
│   └──────────────────┘   └──────────────────────────────┘   │
└─────────────────────┬────────────────────────────────────────┘
                      │  JavaScript fetch (background)
                      ▼
┌─────────────────────────────────────────────────────────────┐
│  GLPI PHP (ajax/get_token.php)                              │
│                                                             │
│  1. Reads connection settings from GLPI database            │
│  2. Logs in to Guacamole REST API → gets auth token        │
│  3. Creates (or reuses) the connection in Guacamole         │
│  4. Returns: { auth_token, connection_id, datasource }      │
└────────────────────────────┬────────────────────────────────┘
                             │  WebSocket
                             ▼
┌─────────────────────────────────────────────────────────────┐
│  Apache Guacamole Server (172.16.195.100:8080)              │
│                                                             │
│  Receives WebSocket connection from browser JS client       │
│  Translates to RDP / SSH / VNC / Telnet                     │
│  Streams screen pixels back to browser                      │
└────────────────────────────┬────────────────────────────────┘
                             │  RDP / SSH / VNC / Telnet
                             ▼
                     Target machine / server
```

---

## 5. What You Can Do With Guacamode

| Feature | Description |
|---|---|
| **Create connection records** | Store all details for a remote machine (name, protocol, IP, credentials) |
| **Connect in-browser** | Open a live session inside the GLPI "Screen" tab |
| **Open fullscreen** | Pop out to a dedicated full-page view for comfortable working |
| **Clipboard sync** | Copy text on your local machine and paste it into the remote session, and vice versa |
| **Mouse & keyboard** | Full mouse (including touch on mobile) and keyboard input forwarding |
| **Auto-resize** | The remote display scales to fit the viewer area |
| **Multiple protocols** | RDP, SSH, VNC, Telnet — one interface for all |
| **Encrypted credentials** | Passwords are encrypted in the database using GLPI's built-in key |
| **GLPI permissions** | Uses GLPI's own rights system — admins control who can view or create connections |
| **Plugin config page** | One place to set the Guacamole server URL and admin credentials |

---

## 6. Supported Protocols

### RDP — Remote Desktop Protocol
Used to connect to **Windows** machines. Shows a full graphical desktop. Supports domain authentication, TLS security, colour depth settings, and custom screen resolution.

- Default port: **3389**

### SSH — Secure Shell
Used to connect to **Linux/Unix** servers via a terminal (text interface). Supports password authentication or private key (PEM) authentication. The terminal renders inside the browser with a readable dark colour scheme.

- Default port: **22**

### VNC — Virtual Network Computing
A graphical protocol that works on many operating systems. Similar to RDP but more platform-neutral. Supported for completeness.

- Default port: **5900**

### Telnet
An older, unencrypted text protocol. Rarely used today but included for legacy devices (some network hardware, old systems).

- Default port: **23**

---

## 7. Step-by-Step: How a Remote Session Actually Works

This section walks through exactly what happens from the moment you click **Connect** to the moment the remote desktop appears on screen.

### Step 1 — You click Connect

The browser's JavaScript sends a request to GLPI's PHP backend. No page reload — this happens silently in the background.

```
Browser JS  →  GET /plugins/guacamode/ajax/get_token.php?connection_id=42
```

### Step 2 — GLPI authenticates with Guacamole

The PHP script (`ajax/get_token.php`) does the following:

1. Reads the connection record (ID 42) from the GLPI database.
2. Reads the Guacamole server settings from the plugin configuration (URL, admin username, admin password).
3. Calls the Guacamole REST API to log in:
   ```
   POST http://172.16.195.100:8080/guacamole/api/tokens
   Body: username=guacadmin&password=guacadmin
   ```
4. Guacamole returns an `authToken` (a temporary key, like a session ticket).

### Step 3 — GLPI creates or reuses the connection in Guacamole

Guacamole has its own internal list of connections. Guacamode needs to register the target machine there before the browser can connect.

- **First time connecting:** GLPI sends the connection details (hostname, port, credentials, protocol settings) to Guacamole's API. Guacamole creates a connection entry and returns an `identifier` (e.g. `"7"`). GLPI saves this identifier back to the database so it can reuse it next time.
- **Subsequent connections:** GLPI already has the `guac_connection_id`. It sends an update (PUT request) to keep the settings fresh in case they were changed in GLPI.

### Step 4 — PHP returns the credentials to the browser

The PHP script responds with a small JSON packet:

```json
{
  "auth_token": "abc123xyz...",
  "connection_id": "7",
  "datasource": "postgresql"
}
```

### Step 5 — Browser loads the Guacamole JavaScript client

The browser dynamically loads `guacamole-common-js/all.min.js` directly from the Guacamole server. This is the official Guacamole client library — it handles drawing pixels, processing mouse/keyboard events, and WebSocket communication.

### Step 6 — WebSocket connection opens

The Guacamole JS client opens a WebSocket connection to the Guacamole server, passing the auth token and connection ID as parameters:

```
wss://172.16.195.100:8080/guacamole/websocket-tunnel
  ?token=abc123xyz...
  &GUAC_DATA_SOURCE=postgresql
  &GUAC_ID=7
  &GUAC_TYPE=c
```

### Step 7 — Guacamole proxies to the target machine

The Guacamole server takes over. It opens an actual RDP/SSH/VNC/Telnet connection to the target machine and starts streaming the screen back to the browser as compressed pixel data over the WebSocket.

### Step 8 — You see the screen

The Guacamole JS library draws the incoming pixel data onto a `<canvas>` element inside the GLPI page. Mouse movements and key presses you make in the browser are sent back through the WebSocket to Guacamole, which forwards them to the remote machine.

The entire round-trip happens in milliseconds.

---

## 8. File Structure — What Each File Does

```
plugins/guacamode/
│
├── setup.php                  Plugin bootstrap — loaded by GLPI on every page
├── hook.php                   Install / uninstall handlers (creates/drops DB table)
│
├── src/
│   ├── Connection.php         The main Connection object (database record + UI + tabs)
│   ├── Config.php             Plugin settings page (Guacamole server URL, credentials)
│   └── RemoteAccess.php       Menu helper (registers the Tools > Remote Access entry)
│
├── front/
│   ├── remoteaccess.php       The connections list page (search results)
│   ├── remoteaccess.form.php  The add/edit/delete form handler
│   ├── connect.php            Standalone fullscreen viewer page
│   └── config.php             The plugin configuration page
│
├── ajax/
│   └── get_token.php          Background PHP that talks to Guacamole REST API
│
└── public/
    ├── guacamode.css          Plugin styles (viewer, toolbar, standalone page)
    └── guacamode.js           Small JS helper (show/hide protocol-specific fields)
```

### `setup.php` — The Entry Point

Every time any GLPI page loads, GLPI includes this file for each installed plugin. Here Guacamode:
- Registers its classes with GLPI's autoloader.
- Adds **Remote Access** to the **Tools** dropdown menu.
- Declares its CSS and JavaScript files so GLPI injects them into every page.
- Registers the config page link in the plugins admin area.

### `hook.php` — Install / Uninstall

When the plugin is installed from the GLPI plugins page, `plugin_guacamode_install()` runs. It:
- Creates the `glpi_plugin_guacamode_connections` table in the database.
- Sets up the permission right so GLPI's profile system can control access.
- Seeds empty configuration values for the Guacamole server settings.

Uninstalling drops the table, removes permissions, and clears the config values.

### `src/Connection.php` — The Heart of the Plugin

This is the most important file. It defines the `Connection` object — the record that stores everything about a remote machine:

- **`showForm()`** — renders the Connection tab (the form with all the settings fields).
- **`showScreenTab()`** — renders the Screen tab with the live viewer, toolbar, and all the JavaScript to drive the Guacamole client.
- **`defineTabs()`** — tells GLPI which tabs to show (Connection tab always; Screen tab only once the record is saved).
- **`getGuacamoleConnectionPayload()`** — builds the JSON payload that gets sent to Guacamole's API to register the connection.
- **`prepareInputForAdd/Update()`** — encrypts passwords before saving; converts empty port/size fields to NULL (required by MySQL).
- **`rawSearchOptions()`** — defines which columns are searchable in the list view.

### `src/Config.php` — Plugin Settings

Stores and retrieves the Guacamole server URL, admin username, admin password, and database type (PostgreSQL or MySQL). The password is encrypted using GLPI's built-in `GLPIKey` encryption before being stored.

### `ajax/get_token.php` — The Bridge

This PHP script is the bridge between the browser and Guacamole. It runs on the GLPI server (which is on the same network as the Guacamole server), so it can reach Guacamole even if the Guacamole admin interface is not exposed to end users. It authenticates, registers the connection, and hands the session token back to the browser.

### `front/connect.php` — Fullscreen Mode

A dedicated page that renders the Guacamole viewer at full browser height, with no GLPI chrome (no navigation bar, no sidebar). Useful for extended remote sessions. Opens in a new browser tab.

---

## 9. The Database

Guacamode adds one table to the GLPI database:

### `glpi_plugin_guacamode_connections`

| Column | Type | Description |
|---|---|---|
| `id` | INT | Auto-incremented primary key |
| `name` | VARCHAR(255) | Friendly name for the connection |
| `comment` | TEXT | Optional notes |
| `protocol` | VARCHAR(20) | `rdp`, `ssh`, `vnc`, or `telnet` |
| `hostname` | VARCHAR(255) | IP address or hostname of the target machine |
| `port` | INT | Port number (NULL = use protocol default) |
| `username` | VARCHAR(255) | Login username for the remote machine |
| `password` | VARCHAR(255) | Encrypted password (AES via GLPI key) |
| `domain` | VARCHAR(255) | Windows domain (RDP only) |
| `security` | VARCHAR(20) | RDP security mode: `any`, `nla`, `rdp`, `tls` |
| `ignore_cert` | TINYINT | Whether to skip TLS certificate validation (RDP) |
| `color_depth` | INT | Colour depth in bits: 8, 16, 24, or 32 (RDP/VNC) |
| `width` | INT | Fixed screen width in pixels (NULL = auto) |
| `height` | INT | Fixed screen height in pixels (NULL = auto) |
| `private_key` | TEXT | PEM private key for SSH key authentication |
| `passphrase` | VARCHAR(255) | Encrypted passphrase for the private key |
| `guac_connection_id` | VARCHAR(64) | The connection identifier assigned by Guacamole |
| `is_deleted` | TINYINT | Soft-delete flag (GLPI standard) |
| `entities_id` | INT | GLPI entity this connection belongs to |
| `is_recursive` | TINYINT | Whether child entities can see this record |
| `date_creation` | TIMESTAMP | When the record was created |
| `date_mod` | TIMESTAMP | When the record was last modified |

The plugin configuration values (URL, admin credentials) are stored in GLPI's own `glpi_configs` table under the namespace `plugin:Guacamode`, using the standard `Config::setConfigurationValues()` mechanism.

---

## 10. Security — Passwords and Credentials

### Stored credentials
Passwords (and SSH key passphrases) are **never stored in plain text**. Before saving, they are encrypted using GLPI's built-in `GLPIKey` class, which uses AES-256-CBC with a key derived from GLPI's unique installation secret (`glpicrypt.key`). Only the GLPI server can decrypt them.

### The proxy pattern
The Guacamole admin password is never sent to the browser. When you click Connect, the **browser asks the GLPI server** to authenticate with Guacamole. The GLPI server (which knows the Guacamole password) does the authentication server-side and returns only a short-lived session token. This means:

- A user with browser access to GLPI **cannot see** the Guacamole admin password.
- The Guacamole admin interface does **not** need to be accessible to end users.

### CSRF protection
All form submissions use GLPI's CSRF token system (`_glpi_csrf_token`). This prevents cross-site request forgery attacks.

### Session-based access
The `ajax/get_token.php` endpoint checks that the requesting user is logged into GLPI and has the `READ` right on the `plugin_guacamode_connection` permission before doing anything.

---

## 11. Configuration Reference

### Plugin Settings (Tools menu → Plugins → Guacamode)

| Setting | What to put here |
|---|---|
| **Guacamole URL** | The base URL of your Guacamole installation, e.g. `http://172.16.195.100:8080/guacamole`. No trailing slash. |
| **Admin Username** | The Guacamole admin account username (default: `guacadmin`). |
| **Admin Password** | The Guacamole admin password. Leave blank when editing other fields if you don't want to change it. |
| **Data Source** | The database backend Guacamole is using: `PostgreSQL` or `MySQL / MariaDB`. This is auto-detected from Guacamole's login response, so the setting is a fallback. |

### Connection Record Fields

| Field | Notes |
|---|---|
| **Name** | Required. Any descriptive label, e.g. "Web Server 01" |
| **Protocol** | RDP / SSH / VNC / Telnet. Changing this shows/hides relevant fields automatically. |
| **Hostname / IP** | Required. The address of the machine to connect to. |
| **Port** | Leave blank to use the protocol default (RDP=3389, SSH=22, VNC=5900, Telnet=23). |
| **Username / Password** | Credentials for logging into the remote machine. |
| **Domain** | (RDP only) Windows Active Directory domain. |
| **Security Mode** | (RDP only) `Any` works in most cases. Use `NLA` for stricter Windows environments. |
| **Ignore TLS Certificate** | (RDP only) Default Yes. Set to No only if the target has a valid trusted certificate. |
| **Color Depth** | (RDP/VNC) Higher = better quality but more bandwidth. 16-bit is a good balance. |
| **Screen Width / Height** | Leave blank for auto-sizing. Set fixed values if the remote machine needs a specific resolution. |
| **Private Key (PEM)** | (SSH only) Paste the entire PEM-format private key if using key-based SSH authentication. |
| **Key Passphrase** | (SSH only) The passphrase protecting the private key, if any. |
| **Comments** | Free-text notes. Not sent to Guacamole. |

---

## 12. Installation and Uninstallation

### Install

1. Copy the `guacamode` folder into `<glpi>/plugins/`.
2. In GLPI, go to **Setup → Plugins**.
3. Find **Guacamode** and click **Install**, then **Enable**.
4. Go to **Setup → Plugins → Guacamode** (or the link that appears) and enter the Guacamole server settings.

### Uninstall

1. In GLPI, go to **Setup → Plugins**.
2. Click **Disable** then **Uninstall** next to Guacamode.

Uninstalling drops the `glpi_plugin_guacamode_connections` table — **all connection records are permanently deleted**. Export them first if needed.

---

## 13. Permissions and Access Control

Guacamode uses GLPI's standard profile rights system. The right name is `plugin_guacamode_connection`.

| Right | What it allows |
|---|---|
| **READ** | View connection records and open remote sessions |
| **WRITE** | Edit existing connection records |
| **CREATE** | Add new connection records |
| **DELETE** | Soft-delete connection records |
| **PURGE** | Permanently delete connection records |

Rights are assigned per GLPI profile. Go to **Administration → Profiles**, open a profile, and look for the **Guacamode** section. Users with the `config` UPDATE right are automatically granted all Guacamode rights during installation.

---

## 14. Technical Deep-Dive (for developers)

This section is for developers who want to understand how the code is structured or extend it.

### GLPI 11 Plugin Architecture

Guacamode follows GLPI 11's PSR-4 namespace convention:

- Namespace: `GlpiPlugin\Guacamode\ClassName`
- Source files: `plugins/guacamode/src/ClassName.php`

This is the modern GLPI plugin standard — no legacy `inc/` directory.

### Connection extends CommonDBTM

`Connection` extends `CommonDBTM` (GLPI's base database-backed object class). This gives it for free:
- Database CRUD (Create, Read, Update, Delete) via `add()`, `update()`, `delete()`
- The standard form header/footer (`showFormHeader()`, `showFormButtons()`)
- Soft-delete via `is_deleted` column
- Entity filtering
- Search engine integration via `rawSearchOptions()`
- The entire GLPI tab system via `defineTabs()` / `getTabNameForItem()` / `displayTabContentForItem()`

### The Tab System

The two-tab layout (Connection + Screen) is driven by GLPI's native `Ajax::createTabs()` system:

```
defineTabs()                 ← declare which tabs exist
getTabNameForItem()          ← return the tab label HTML
displayTabContentForItem()   ← render the tab content (loaded via AJAX)
```

The "Screen" tab is only added when `$this->fields['id'] > 0` — i.e. only for saved records, not on the creation form.

`getIcon()` returns `'ti ti-plug'` — GLPI 11's `addDefaultFormTab()` reads this and puts the icon on the primary "Remote Connection" tab automatically.

### Inline AJAX-safe JavaScript

GLPI loads tab content via jQuery's `.html()`, which **does** execute `<script>` tags. The Guacamole viewer JavaScript is therefore included inline inside `showScreenTab()` as a self-contained IIFE (Immediately Invoked Function Expression). No external JS file needed for the viewer.

### The `guac_connection_id` Column

When a connection is used for the first time, Guacamode registers it with the Guacamole API and stores the returned identifier (`guac_connection_id`). On subsequent connects, it reuses this identifier (and sends a PUT to update the settings in case they changed in GLPI). This avoids creating duplicate connections in Guacamole for the same GLPI record.

### Config class — `protected static $notable = true`

The `Config` class uses `$notable = true` because it does not have its own database table. All settings are stored in GLPI's standard `glpi_configs` table via `GlpiConfig::setConfigurationValues('plugin:Guacamode', [...])`.

### Password Encryption

```php
// Encrypt before saving
$input['password'] = (new GLPIKey())->encrypt($plaintext);

// Decrypt when reading
$plain = (new GLPIKey())->decrypt($this->fields['password']);
```

`GLPIKey` uses the server's `glpicrypt.key` file — encrypted values are bound to that specific GLPI installation.

### MySQL Strict Mode Fix

MySQL strict mode rejects an empty string `''` being inserted into an INT column. GLPI's HTML forms submit empty string for blank number fields. The `sanitizeIntegerFields()` method converts `''` to `null` for `port`, `width`, `height`, and `color_depth` before the record reaches the database.

### The WebSocket URL Transform

Guacamole's websocket tunnel is at the same host as the HTTP API but uses `ws://` or `wss://` instead of `http://` or `https://`. The transform is a simple regex:

```php
$ws_url = preg_replace('/^http(s?):\/\//', 'ws$1://', $guacamole_url);
```

---

## 15. Known Behaviours and Gotchas

### The browser must reach the Guacamole server directly
The WebSocket for the actual remote session goes from **the user's browser** to **the Guacamole server**. GLPI does not proxy this traffic. If the Guacamole server is on a private network and the user's browser is on a different network, the connection will fail at the WebSocket stage even though the token fetch worked.

### `guac_connection_id` persists across credential changes
If you change the username/password on a connection in GLPI, the settings are pushed to Guacamole via a PUT update at connect time. The `guac_connection_id` does not change — only the connection parameters are updated.

### SSH terminal needs a visible colour scheme
By default, Guacamole's SSH terminal can render with a transparent background, which appears black on some systems. Guacamode forces `color-scheme: gray-black` and `font-size: 12` for all SSH connections to ensure the terminal is always readable.

### Password field shows blank on edit
When editing a connection, the password field is always shown blank. This is intentional — passwords are stored encrypted and are never sent to the browser. If you leave the field blank, the existing encrypted value is kept. Only enter a value if you want to change the password.

### Guacamole connection names are kept in sync
Every time you connect, Guacamode sends the latest connection name and settings from GLPI to Guacamole. So if you rename a connection in GLPI, the name updates in Guacamole on the next connect.

---

## 16. Glossary

| Term | Meaning |
|---|---|
| **GLPI** | The IT asset management platform this plugin runs inside |
| **Guacamole** | The remote desktop gateway server that does the actual connecting |
| **RDP** | Remote Desktop Protocol — Microsoft's protocol for graphical remote access to Windows |
| **SSH** | Secure Shell — encrypted protocol for terminal access, mainly used with Linux/Unix |
| **VNC** | Virtual Network Computing — cross-platform graphical remote desktop protocol |
| **Telnet** | Old, unencrypted terminal protocol; mostly used for legacy hardware |
| **WebSocket** | A persistent two-way connection between a browser and a server, used here to stream the remote desktop |
| **REST API** | A standard way for applications to talk to each other over HTTP. Guacamole exposes one; Guacamode uses it |
| **Auth Token** | A temporary credential issued by Guacamole after login, valid for one session |
| **Plugin** | An add-on that extends GLPI's built-in functionality without modifying GLPI's own code |
| **PSR-4** | A PHP coding standard that maps class names to file paths — used by GLPI 11 plugins |
| **CSRF Token** | A security mechanism that prevents malicious websites from submitting forms on your behalf |
| **AES-256** | A strong encryption algorithm used to protect stored passwords |
| **CommonDBTM** | GLPI's base class for any object that has its own database table |
| **Entity** | A GLPI organisational unit (company, site, department) used to partition data |
| **Profile Right** | A GLPI permission attached to a user profile controlling what they can see/do |
| **IIFE** | A JavaScript pattern where a function runs immediately and keeps its variables private |
| **PEM** | A text format for storing cryptographic keys (SSH private keys, TLS certificates) |
