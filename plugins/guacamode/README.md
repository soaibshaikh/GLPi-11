# Guacamode — GLPI Plugin

**Guacamode** embeds a full remote desktop client directly inside GLPI. Open SSH, RDP, VNC, or Telnet sessions to any machine — right in your browser, without installing any additional software.

---

## What It Can Do

| Feature | Detail |
|---|---|
| **In-browser remote sessions** | Launch RDP, SSH, VNC, or Telnet sessions from inside GLPI — no client app needed |
| **Embedded Screen tab** | The remote desktop appears as a tab on the connection record, inside the GLPI interface |
| **Fullscreen mode** | Pop out to a dedicated full-page view (opens in a new tab) for extended sessions |
| **Clipboard sync** | Paste text from your local clipboard into the remote session, and copy text back |
| **Full mouse and keyboard** | All mouse buttons, scroll wheel, and keyboard shortcuts forwarded to the remote machine |
| **Touch support** | Basic touch input works in fullscreen mode (mobile / tablet) |
| **Auto-resize** | The remote desktop automatically scales to fill the viewer area; resizes when the window resizes |
| **Auto-reconnect on F5** | If you refresh the page mid-session, the plugin reconnects automatically |
| **Multiple protocols** | SSH (port 22), RDP (port 3389), VNC (port 5900), Telnet (port 23) |
| **Encrypted credentials** | Passwords are stored encrypted (AES-256) — never in plain text |
| **Role-based access** | Uses GLPI's native profile rights system — control who can view or manage connections |
| **Configurable terminal** | SSH/Telnet font size (10–24 pt) is set per-connection |
| **Domain authentication** | RDP connections support Windows Active Directory domain login |
| **RDP audio playback** | RDP sessions advertise browser audio support in **fullscreen mode** (`front/connect.php`). The embedded Screen tab does not support audio — use the fullscreen tab for audio |

---

## Requirements

| Component | Requirement |
|---|---|
| GLPI | Version 11.0.0 – 11.0.x |
| Apache Guacamole | Any recent version with a REST API (1.4+ recommended) |
| Guacamole backend DB | PostgreSQL or MySQL/MariaDB |
| GLPI server → Guacamole | Network access (the GLPI server must be able to reach Guacamole's HTTP port) |
| Browser → Guacamole | Network access (the user's browser must be able to reach Guacamole's WebSocket port) |
| PHP | 8.1+ (whatever GLPI 11 requires) |
| PHP extensions | `curl`, `json` (standard — already required by GLPI) |

---

## Installation

### Step 1 — Copy the plugin

Place the `guacamode` folder inside your GLPI plugins directory:

```
/var/www/html/glpiLAB/plugins/guacamode/
```

The folder name **must** be `guacamode` — GLPI identifies plugins by directory name.

### Step 2 — Install via GLPI

1. Log into GLPI as a Super-Admin.
2. Go to **Setup → Plugins**.
3. Find **Guacamode** in the list.
4. Click **Install** — this creates the database table and sets up permissions.
5. Click **Enable** — the plugin is now active.

### Step 3 — Configure the Guacamole server connection

1. Go to **Setup → General**.
2. Click the **Guacamode** tab (in the left sidebar).
3. Fill in:
   - **Guacamole URL** — the base URL of your Guacamole server, e.g. `http://172.16.195.100:8080/guacamole` (no trailing slash).
   - **Admin Username** — the Guacamole administrator username (default: `guacadmin`).
   - **Admin Password** — the Guacamole administrator password.
   - **Data Source** — select **PostgreSQL** or **MySQL / MariaDB** to match your Guacamole setup.
4. Click **Save**.

Alternatively, go to **Setup → Plugins** and click the configuration link next to Guacamode.

---

## How to Add a Remote Connection

1. In the top menu, go to **Tools → Remote Access**.
2. Click the **+** (Add) button in the page header.
3. Fill in the connection form:

| Field | What to enter |
|---|---|
| **Name** | A friendly label — anything you like, e.g. "Web Server 01" |
| **Protocol** | Choose SSH, RDP (Windows remote desktop), VNC, or Telnet |
| **Hostname / IP** | The IP address or DNS name of the machine to connect to |
| **Port** | Leave blank to use the default (RDP=3389, SSH=22, VNC=5900, Telnet=23) |
| **Username** | The login username on the remote machine |
| **Password** | The login password (stored encrypted) |
| **Domain** | (RDP only) Windows Active Directory domain name, if needed |
| **Font Size** | (SSH / Telnet only) Terminal font size in points; default is 14 pt |
| **Comments** | Any notes for your own reference |

4. Click **Add** to save the connection.

---

## How to Connect to a Remote Machine

1. Go to **Tools → Remote Access**.
2. Click the connection record you want to open.
3. Click the **Screen** tab.
4. Click the **Connect** button in the toolbar.
5. The remote desktop or terminal will appear in the viewer area within a few seconds.

**To open in fullscreen:** Click the maximize icon (↗) in the toolbar. This opens a new browser tab with the session filling the entire screen. Press **Fullscreen** on the toolbar of that page for true OS-level fullscreen.

**To disconnect:** Click the **Disconnect** button in the toolbar.

---

## Permissions and Access Control

Guacamode uses GLPI's standard profile-based permission system.

| Right | What it allows |
|---|---|
| **Read** | View connection records and launch remote sessions |
| **Update** | Edit existing connection records |
| **Create** | Add new connection records |
| **Delete** | Soft-delete connection records (recoverable) |
| **Purge** | Permanently remove connection records |

**Default rights set on install:**
- Super-Admin → full access
- Admin → full access
- Technician → Read only
- All other profiles → no access

**To change rights for a profile:**
1. Go to **Administration → Profiles**.
2. Open the profile to edit.
3. Click the **Remote Access** tab.
4. Check or uncheck the rights you want.
5. Click **Save**.

---

## Uninstalling

1. Go to **Setup → Plugins**.
2. Click **Disable** next to Guacamode.
3. Click **Uninstall**.

> **Warning:** Uninstalling drops the `glpi_plugin_guacamode_connections` database table. All stored connection records are permanently deleted. Export them first if needed.

---

## Troubleshooting

### "Guacamole server URL is not configured"
Go to **Setup → General → Guacamode** tab and save the Guacamole server URL, username, and password.

### "Could not reach Guacamole server"
- Verify the URL in the Guacamode settings (e.g. `http://172.16.195.100:8080/guacamole`).
- Confirm the GLPI server can reach the Guacamole server: `curl http://172.16.195.100:8080/guacamole/api/languages` from the GLPI server.
- Check that Guacamole is running: `systemctl status guacd tomcat9` (or equivalent).

### "Guacamole authentication failed"
The username/password in the plugin settings do not match what Guacamole expects. Try logging into the Guacamole web UI at `http://172.16.195.100:8080/guacamole` manually to confirm they work.

### "Could not load guacamole-common-js"
The **browser** could not reach the Guacamole server's URL to download the JavaScript client. Check:
- Your browser (not just the GLPI server) has network access to the Guacamole server.
- The URL you configured is reachable from the browser (not just from the server).

### "Tunnel closed before opening"
Guacamole's WebSocket refused the connection. Common causes:
- The target machine (RDP/SSH/VNC server) is offline or the port is blocked by a firewall.
- Wrong hostname/IP or port in the connection record.
- For RDP: Windows Remote Desktop is not enabled on the target machine.

### Screen appears but is very small
If the session opens at a tiny fixed size, the viewer dimensions were not sent to `get_token.php`. This can happen if the viewer element has zero width/height at the time you clicked Connect (e.g. the tab was not fully rendered). Try disconnecting and connecting again. In fullscreen mode this is less likely because the page takes up the full window.

### No sound when playing audio (RDP -> YouTube)
Audio is only available in the **fullscreen viewer** (click the ↗ icon to open a new tab). The embedded Screen tab inside GLPI does not support audio. If you are using the embedded tab, switch to fullscreen first.

If you are in fullscreen and still hear nothing:
- Start a fresh RDP session after changing audio-related code or Guacamole settings.
- Click once inside the remote desktop if the browser blocks autoplay.
- Confirm the target Windows machine allows Remote Audio Playback / audio redirection.
- Confirm the Guacamole server and `guacd` installation include audio support/codecs.
- Check the local browser/OS volume mixer and tab mute state.

### Keystrokes go to GLPI instead of the remote session
Click inside the remote desktop canvas first to give it focus. If this still happens and you are using the embedded Screen tab (not fullscreen), check that you are not accidentally focusing a GLPI input field.

### Connection record shows stale hostname in Guacamole admin
Every time you click Connect, the plugin pushes the latest settings from GLPI to Guacamole. If you changed the hostname in GLPI, the next Connect will update it in Guacamole automatically.

---

## How It Works (Short Version)

1. You click **Connect** in GLPI.
2. GLPI's PHP (running on the server) logs into Guacamole using the admin credentials from the plugin settings and registers the connection.
3. GLPI returns a short-lived session token to your browser.
4. Your browser loads the Guacamole JavaScript client from the Guacamole server and opens a WebSocket.
5. Guacamole opens the actual RDP/SSH/VNC/Telnet session to the target machine and streams the screen back to your browser as pixels.

Your browser talks to Guacamole directly via WebSocket; GLPI's PHP is only involved in the initial handshake. Passwords are never sent to the browser.

---

## Version History

| Version | Date | Summary |
|---|---|---|
| 1.1.2 | 2026-06-16 | Full-window new-tab sizing and RDP browser audio playback support (fullscreen only). **Note:** `PLUGIN_GUACAMODE_VERSION` in `setup.php` was not bumped and still reads `'1.1.1'`; update it before publishing. |
| 1.1.1 | 2026-06-15 | Terminal resize fix; configurable SSH/Telnet font size |
| 1.1.0 | 2026-06-15 | Five bug fixes: stale canvas, small session size, doubled keystrokes, keys leaking to GLPI inputs, auto-reconnect on F5 |
| 1.0.0 | — | Initial release |

---

## Developer Documentation

For information on the code architecture, all functions, the "change X → impacts Y" reference, and how to add features, see **[DEVELOPER.md](DEVELOPER.md)**.


## Contributing

* Open a ticket for each bug/feature so it can be discussed
* Follow [development guidelines](http://glpi-developer-documentation.readthedocs.io/en/latest/plugins/index.html)
* Refer to [GitFlow](http://git-flow.readthedocs.io/) process for branching
* Work on a new branch on your own fork
* Open a PR that will be reviewed by a developer
