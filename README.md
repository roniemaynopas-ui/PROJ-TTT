# MatiSafe — Disaster Education and Emergency Response System

**Be Prepared. Stay Safe. MatiSafe.**
Location: Mati City, Davao Oriental, Philippines.

MatiSafe is a web-based disaster management system with two separate interfaces —
a **Resident Dashboard** and an **Administrator Dashboard** — both connected to the
same MySQL database. Residents receive disaster alerts, view a hazard map, find
evacuation centers and routes, call emergency hotlines, and report incidents.
Administrators manage alerts, centers, incidents, hazard zones, hotlines,
barangays, users, and system settings.

Built with **HTML5, CSS3, Vanilla JavaScript, PHP (PDO) and MySQL**, plus
**Leaflet.js + OpenStreetMap** as the only permitted mapping-library exception.
The Web Push sender uses Minishlink Web Push and requires PHP 8.2+.

---

## Technology stack

| Layer        | Technology |
|--------------|------------|
| Markup       | HTML5 |
| Styling      | CSS3 (custom, no Bootstrap/Tailwind) |
| Client logic | Vanilla JavaScript (fetch, Geolocation API, localStorage) |
| Server       | PHP 8.2+ with PDO, OpenSSL and cURL |
| Database     | MySQL 5.7+ / MariaDB 10.x (InnoDB, utf8mb4) |
| Map          | Leaflet.js + OpenStreetMap tiles (only mapping-library exception) |
| Routing      | OSRM public demo service (clearly-labelled fallback to straight-line estimate) |

No Laravel, React, Vue, Angular, jQuery, Node.js, Bootstrap, Tailwind, or other
frameworks are used.

---

## Project structure

```
MatiSafe/
├── index.php              # public MatiSafe landing page and emergency information
├── login.php              # shared login (role-based redirect)
├── register.php           # resident registration
├── forgot-password.php    # password reset flow
├── logout.php
├── config/
│   └── database.php       # PDO connection (edit credentials here)
├── includes/
│   ├── auth.php           # sessions, login, register, profile
│   ├── admin_auth.php     # admin guard + last-admin protection
│   ├── functions.php      # shared helpers (escaping, CSRF, lookups, haversine)
│   ├── header.php         # topbar + role-aware sidebar
│   └── footer.php
├── resident/              # 10 resident pages
├── admin/                 # 10 admin pages
├── api/                   # 6 JSON endpoints (alerts, centers, incidents, hazards, hotlines, dashboard)
├── assets/css|js|images
├── uploads/incidents/     # incident photos (writable)
├── database/migrations/   # additive database migrations
└── README.md
```

---

## Installation (XAMPP)

1. **Install XAMPP** and open the XAMPP Control Panel.
2. Start **Apache** and **MySQL**.
3. Copy the entire `MatiSafe` folder into `C:\xampp\htdocs\MatiSafe\`.
4. Open **phpMyAdmin** (http://localhost/phpmyadmin).
5. Set up `matisafe_db` using your organization’s private database schema and
   administrator-provisioning process. The local demonstration dump
   `database/matisafe_db.sql` is intentionally excluded from this public
   repository because it contains seeded demo accounts and passwords. Never
   publish or deploy those demo credentials.
6. Copy `config/database.local.example.php` to
   `config/database.local.php` and enter the database host, name, username,
   password, and port supplied by your host. This local file is git-ignored.
   Environment variables named `MATISAFE_DB_HOST`, `MATISAFE_DB_PORT`,
   `MATISAFE_DB_NAME`, `MATISAFE_DB_USER`, `MATISAFE_DB_PASS`, and
   `MATISAFE_DB_CHARSET` can also configure the connection and take precedence.
   - Host: `127.0.0.1`
   - MySQL port: `3306` (XAMPP may use `3308`)
   - Database: `matisafe_db`
   - Username: `root`
   - Password: *(empty)*
7. Open the system in your browser:

   - Public homepage: `http://localhost:8080/MatiSafe/` (if Apache uses port 8080)
   - Login: `http://localhost:8080/MatiSafe/login.php`
   - Registration: `http://localhost:8080/MatiSafe/register.php`

8. Install server-side Web Push dependencies from the MatiSafe folder:

   ```sh
   composer install --no-dev
   ```

9. Apply `database/migrations/20261212_pwa_push.sql` once to the configured
   database. This additive migration creates resident device-subscription
   storage without dropping or rewriting existing data.

10. In XAMPP, ensure `OPENSSL_CONF` points to an existing OpenSSL config file
    before starting Apache (for example
    `C:\xampp\php\extras\ssl\openssl.cnf`). Restart Apache after changing the
    environment. Push setup checks that PHP can create P-256 keys and will
    report an error if OpenSSL is unavailable.

Use `http://localhost/MatiSafe/` instead if Apache uses its default port 80.
The root URL opens the public `index.php` homepage. The `index.html` file only
explains the setup; Apache/PHP and MySQL are required. VS Code Live Server
cannot execute PHP or connect the registration form to MySQL.

### Free-hosting trial

[InfinityFree](https://www.infinityfree.com/) currently advertises a free
subdomain, PHP 8.4, MySQL 8, and SSL. You must create the hosting account,
database, and FTP/File Manager access yourself; this repository cannot create
those accounts or a live URL. Upload the application files and Composer
dependencies, then add the host-provided database settings in the
git-ignored `config/database.local.php`. The public repository intentionally
does not include the local demonstration database dump or its demo accounts.

Before relying on any free host, confirm HTTPS works for the assigned
subdomain, PHP cURL/OpenSSL are enabled, outbound HTTPS requests to Web Push
services are allowed, and the database contains your privately provisioned
MatiSafe data. Free shared hosting is suitable only for testing, not official
emergency operations.

All sample hazard polygons and route distances in the local demonstration
database are **not official hazard boundaries or verified routes**.

### Permissions

Make `uploads/` and `uploads/incidents/` writable by the web server
(XAMPP usually handles this on Windows; on Linux: `chmod -R 775 uploads`).

---

## Features

### Resident module
- Public homepage with emergency alerts, OpenStreetMap preview, evacuation
  centers, preparedness information, and emergency hotlines.
- Database-backed resident registration, login, logout, forgot-password,
  profile, and change password. Registration loads barangays from MySQL and
  sends successful residents to the login page.
- Dashboard: welcome, emergency alert banner, stat cards, map preview,
  nearest open evacuation center, evacuation route, hotline cards,
  recent reports, connectivity status.
- Disaster map (OpenStreetMap + Leaflet): evacuation center markers
  (colored by availability), hazard polygons (colored by risk), recent
  incident markers, Locate Me, zoom, reset, per-hazard layer toggles,
  hazard/center info panels.
- Disaster Alerts page with automatic refresh.
- Evacuation Centers list with occupancy bars, amenities, search, Get Route.
- Evacuation Route page: pick a destination, Locate Me, compute route via OSRM
  (with clearly-labelled straight-line fallback), plus a known-routes table
  with accessibility status.
- Emergency Hotlines with Call Now (`tel:`) links.
- Report Incident: all required fields, GPS capture, photo upload
  (validated type/size), status history.
- My Reports: list + detail with full status timeline and admin remarks.
- Preparedness Guide (Typhoon, Earthquake, Flood, Tsunami/Storm Surge) + go-bag.
- Offline mode: connectivity indicator, cached hotlines/centers,
  locally-queued incident reports that auto-sync on reconnect.
- Installable PWA: MatiSafe app icons, standalone display, mobile install
  instructions, responsive bottom navigation, and versioned service-worker
  updates.
- Offline PWA: branded offline landing page, saved hotlines and evacuation
  center information marked as potentially outdated, and a clear notice that
  active alerts, maps, routes, and live status require connectivity. Disaster
  alerts are deliberately not served from the offline cache as current.
- Emergency Web Push: residents can opt in per device; only an administrator
  publishing an alert can trigger an official notification. Notifications
  include the issuing authority/source, publication time, and an in-app link.

### Administrator module
- Dashboard: live stat cards, recent incidents, recent alerts, occupancy
  table, recent activity log (all database-driven).
- Alert management: create/edit/publish/deactivate/delete, multi-barangay
  assignment, severity/type filters, expiry.
- Evacuation center management: add/edit/delete, occupancy quick-update
  (validated ≤ capacity), amenities, coordinates, availability.
- Incident management: search + filter (type/barangay/status/date), detail
  view with photo + reporter, status update with remarks, full status history.
- Hazard map management: draw detailed polygon areas by clicking on the map,
  drag boundary points to edit, or paste/preview GeoJSON; set risk level,
  barangay, source, and activate/deactivate. Admin and resident maps include
  optional satellite imagery alongside the street map in the full maps.
- Hotline, Barangay, and User management (activate/deactivate, role change,
  admin password reset, last-admin protection).
- System settings: identity, map tile/attribution/center, routing URL,
  language, offline toggle, logo upload, emergency push setup, admin password.
- Audit logs with filters.

### Security
- PDO prepared statements everywhere (SQL-injection safe).
- Output escaping (`e()`) for XSS prevention.
- CSRF tokens on every form and mutating API call.
- Bcrypt password hashing (`password_hash`/`password_verify`).
- Session hardening (httponly, SameSite=Lax, regenerate on login).
- Role-based access guards (`require_resident` / `require_admin`).
- Validated, size-limited, MIME-checked file uploads.
- Last-admin protection (cannot demote/remove your own final admin access).

---

## OpenStreetMap integration

- Tile service: `https://tile.openstreetmap.org/{z}/{x}/{y}.png`
- Initial center: Mati City (6.9549, 126.2160), default zoom 14.
- Attribution `© OpenStreetMap contributors` linked to
  https://www.openstreetmap.org/copyright (configurable in Settings).
- Evacuation centers and hazard geometry are stored in MySQL and served by
  PHP endpoints (`api/centers.php`, `api/hazards.php`) — never hardcoded in JS.
- Resident location uses the browser Geolocation API (permission-based).
- Routing uses the public OSRM demo service; if unreachable, a straight-line
  haversine estimate is shown **and explicitly labelled as an estimate**.
- Offline: no bulk tile downloading. A clear "map tiles unavailable" notice
  appears when tiles cannot load.

> For production traffic, configure a proper tile provider and routing
> instance in Admin → Settings (map tile URL, routing service URL).

---

## Testing checklist

### Auth
- [ ] `http://localhost/MatiSafe/` redirects to login when logged out.
- [ ] Admin login → redirects to `/admin/dashboard.php`.
- [ ] Resident login → redirects to `/resident/dashboard.php`.
- [ ] Wrong password shows an error (no account enumeration).
- [ ] Register a new resident → auto-login → resident dashboard.
- [ ] Forgot password flow generates a reset link and resets the password.
- [ ] Logout ends the session and returns to login.
- [ ] A logged-out user hitting `/admin/dashboard.php` is bounced to login.

### Resident
- [ ] Dashboard shows active alert banner, stat cards, map preview, nearest center.
- [ ] Disaster Map loads OSM tiles, center markers (colored), hazard polygons,
      incident markers; layer toggles work; Locate Me requests permission.
- [ ] Clicking a hazard polygon fills the hazard info panel.
- [ ] Clicking a center marker shows its popup; "Get Route" works.
- [ ] Alerts page auto-refreshes (timestamp updates every 60s).
- [ ] Evacuation Centers search filters cards; occupancy bars render.
- [ ] Evacuation Route: choose center → Locate Me → Compute Route draws a line
      and shows distance/time (or labelled estimate if OSRM is down).
- [ ] Hotlines "Call Now" opens `tel:` link.
- [ ] Report Incident: submit with photo → appears in My Reports with status
      Submitted; GPS capture fills lat/lng.
- [ ] My Reports detail shows status timeline and admin remarks.
- [ ] Profile update + change password work.
- [ ] Preparedness Guide renders all four hazards.

### Admin
- [ ] Dashboard stat cards match database counts.
- [ ] Create a new alert, assign barangays, publish → it appears on the
      resident dashboard and Alerts page.
- [ ] Edit / deactivate / delete an alert works.
- [ ] Add an evacuation center, set occupancy above capacity → blocked.
- [ ] Quick occupancy update auto-sets "Full" when occupancy reaches capacity.
- [ ] Incident list filters (type/barangay/status/date/search) work.
- [ ] Open an incident, change status + remarks → resident sees the new
      status in My Reports timeline.
- [ ] Create a hazard zone by drawing polygon points or a rectangle on the map
      → GeoJSON saved; drag boundary points to adjust an existing polygon.
- [ ] Toggle/delete hazard zones work.
- [ ] Add/edit/toggle/delete hotlines, barangays.
- [ ] Change a resident's role and status; try to demote yourself as the last
      admin → blocked with an error.
- [ ] Reset a user's password.
- [ ] System settings save (name, tagline, map config); upload a logo → appears
      in the sidebar.
- [ ] Audit logs record every admin action with user + timestamp.

### Offline
- [ ] Open DevTools → Network → Offline. The sidebar/connectivity indicator
      switches to "Offline".
- [ ] Submit an incident report while offline → queued locally, redirected to
      My Reports with a pending notice.
- [ ] Switch back to Online → report auto-syncs to the server and appears in
      My Reports / Admin incidents.
- [ ] Disconnect map tiles → "map tiles unavailable" notice appears.
- [ ] Visit MatiSafe while online, then disconnect and open a route; the
      offline page shows saved contacts/centers with their saved timestamp and
      warns that availability, alerts, maps, and routes may be outdated.
- [ ] Reconnect; queued incident reports sync and live pages refresh.

### PWA
- [ ] Open MatiSafe on `localhost` or HTTPS; the browser registers `sw.js`.
- [ ] Install from the Install App button, or follow its Android/desktop/iOS
      browser-menu instructions. Confirm the icon and standalone launch.
- [ ] Change the service-worker cache version, reload, and accept the update
      prompt. Confirm old versioned caches are removed.
- [ ] In Admin → Settings → Emergency Push Notifications, set a DRRMO/admin
      contact email and generate VAPID keys. Each resident opts in from
      **Enable Alerts** on their own device.
- [ ] Publish a test alert as an administrator and confirm subscribed devices
      receive a notification that opens the corresponding resident alert.
- [ ] For iPhone/iPad push, install MatiSafe to the Home Screen first; Web Push
      requires iOS/iPadOS 16.4 or newer.

### Security
- [ ] Inspect a form POST — a `csrf_token` is sent.
- [ ] SQL is prepared (no string-interpolated queries).
- [ ] Passwords are bcrypt-hashed in the `users` table.
- [ ] Uploaded photos are MIME-validated and size-limited.

---

## Notes & limitations

- Service workers, installation, and Web Push require HTTPS in production.
  Browsers allow `localhost` for local development; a plain HTTP LAN IP is
  not a secure context.
- When releasing cached shell or data changes, increment the `shell-vN` and
  `public-data-vN` names in `sw.js`; activation removes the previous MatiSafe
  cache versions.
- Run `composer install --no-dev` after deployment and keep `vendor/` out of
  public uploads. Keep the VAPID private key confidential; it is stored
  server-side in the administrator-only system settings.
- Web Push requires PHP 8.2+, OpenSSL P-256 support, cURL, a valid VAPID
  contact email, and the database migration above. iOS notifications work
  only for installed Home Screen web apps on iOS/iPadOS 16.4+.
- Free shared hosting is suitable only for demonstration/testing, not official
  emergency operations. Check PHP 8.2+, MySQL, HTTPS, Composer dependency
  upload, and outbound HTTPS support for push before choosing a host.
- Hazard polygons, evacuation-route distances, and travel times are
  **demonstration data** — replace them with DRRMO/MGB/PAGASA-verified data
  before any real-world use.
- The forgot-password flow shows the reset link on screen because local XAMPP
  has no mail server. In production, email the link instead.
- OSRM uses the public demo instance (rate-limited). For production, run your
  own OSRM instance or another OSM-based router and set its URL in Settings.
- This package was developed for a college capstone / academic context.
