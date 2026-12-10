<div align="center">
  <a href="https://vera-tag.com">
    <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="250">
  </a>

  <h1>AI content disclosures, seamlessly connected to Concrete CMS.</h1>

  <p>
    The official <strong>vera[tag] Concrete CMS add-on</strong> by <strong>Kladero GmbH</strong>.<br>
    Synchronize disclosure data from vera[tag], manage your integration in the Concrete Dashboard,
    and deliver language-aware AI content disclosures to your visitors.
  </p>

  <p>
    <a href="https://vera-tag.com"><strong>Explore vera[tag]</strong></a>
    &nbsp;·&nbsp;
    <a href="#getting-started"><strong>Get started</strong></a>
    &nbsp;·&nbsp;
    <a href="#build-from-source"><strong>Build from source</strong></a>
    &nbsp;·&nbsp;
    <a href="#how-it-works"><strong>How it works</strong></a>
  </p>

  <p>
    <img alt="Release 1.0.0" src="https://img.shields.io/badge/release-1.0.0-0066FF?style=flat-square">
    <img alt="Concrete CMS 9.5.7" src="https://img.shields.io/badge/Concrete%20CMS-9.5.7-1E90FF?style=flat-square">
    <img alt="PHP 8.4" src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white">
    <img alt="License GPL version 2 or later" src="https://img.shields.io/badge/license-GPLv2%2B-002255?style=flat-square">
    <img alt="Source available" src="https://img.shields.io/badge/source-available-10B981?style=flat-square">
  </p>
</div>

![vera[tag] for Concrete CMS — product overview](docs/images/veratag-concrete-banner.png)

> **Disclosure data belongs in one place.** Manage your AI content disclosures in the vera[tag] platform; let the Concrete CMS add-on take care of synchronization and delivery on your site.

---

## At a glance

| Capability | Description |
| :-- | :-- |
| **Centralized disclosure management** | Connect a Concrete CMS site to its corresponding vera[tag] channel. |
| **Automatic synchronization** | Fetch current disclosure data every 45 minutes through a Concrete scheduled task. |
| **Optional push updates** | Receive authenticated changes from vera[tag] without waiting for the next scheduled pull. |
| **Language-aware delivery** | Use the page's locale or the visitor's preferred languages, according to the configured mode and available disclosure translations. |
| **Content visibility** | Review synchronized content, disclosure-related issues and render-script status. |
| **Native Dashboard area** | A **vera[tag]** entry in the Dashboard with its own pages and a setup checklist. |

### Explore the admin experience

<table>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/concrete-general.png" alt="vera[tag] General page showing the channel and connection overview" width="100%"><br>
      <strong>01 — General</strong><br>
      <sub>Connection overview, channel information, and synchronization status.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/concrete-content.png" alt="vera[tag] Content page with synchronized content and disclosure information" width="100%"><br>
      <strong>02 — Content</strong><br>
      <sub>Content overview, disclosure status, and render-script information.</sub>
    </td>
  </tr>
  <tr>
    <td width="50%" valign="top">
      <img src="docs/images/concrete-synchronization.png" alt="vera[tag] Synchronization page showing pull and push activity" width="100%"><br>
      <strong>03 — Synchronization</strong><br>
      <sub>Latest pull and push activity, with status and diagnostics.</sub>
    </td>
    <td width="50%" valign="top">
      <img src="docs/images/concrete-settings.png" alt="vera[tag] Settings page with add-on configuration" width="100%"><br>
      <strong>04 — Settings</strong><br>
      <sub>API connection, domain verification, optional push, language preferences, and setup status.</sub>
    </td>
  </tr>
</table>

---

## Getting started

### Requirements

| For a Concrete CMS installation | Requirement |
| :-- | :-- |
| **Concrete CMS** | **9.5.7** |
| **PHP** | **8.4** (the add-on declares `>=8.4.0 <8.5.0`) with the `json`, `mbstring`, `pdo` and `sodium` extensions |
| **Server** | A working HTTPS site, outbound HTTPS, shell access and a cron job |
| **Dashboard account** | An administrator who may install packages and open the vera[tag] pages |
| **vera[tag]** | A vera[tag] account, a Concrete-enabled channel, and an API key |
| **Channel verification** | Follow the domain-verification instructions in the vera[tag] platform |

An installed site does not need Node.js.

### 1. Install the add-on

**With Composer**, from your Concrete project root. The package type is `concrete5-package`, so `composer/installers` places it in `packages/veratag`:

```bash
composer config repositories.veratag vcs https://github.com/kladero-official/veratag-concretecms-addon
composer require kladero/veratag-concretecms-addon:^1.0
```

**From the release ZIP**: download `veratag-concretecms-addon-1.0.0.zip` from the release assets and extract the `veratag` folder it contains into the `packages/` folder of your site, so that `packages/veratag/controller.php` exists.

Then install the package, either in **Dashboard → Extend Concrete → Add Functionality** or on the command line:

```bash
concrete/bin/concrete c5:package:install veratag
```

The installation creates the add-on's database tables, the four **Dashboard → vera[tag]** pages and the `veratag_synchronize` task.

### 2. Prepare the server (one-time)

The add-on cannot change environment, cron, task or web-server configuration itself:

| Step | Automatic? | What to do |
| :-- | :-- | :-- |
| Encryption key | **Manual** | Set `VERATAG_STORAGE_KEY` for the web server **and** for the command line, see below. |
| Scheduler | **Manual** | Add the cron entry below. |
| Task schedule | **Manual** | Schedule the `veratag_synchronize` task every 15 minutes. |
| Renderer directory | **Created on recheck** | PHP needs write access to `application/files/veratag/render-scripts/`. **Recheck and repair package-owned setup** creates the folder when it can. |
| `Authorization` header for push | **Manual** | Only needed for push. See [step 4](#4-choose-your-synchronization-setup). |
| Page caching | **Manual** | Do not serve disclosed pages from a full-page cache that ignores updates or the visitor's language. |

**Encryption key.** The add-on stores the API key and the push credential encrypted. Generate a key once and make it available to PHP as the environment variable `VERATAG_STORAGE_KEY`, in the environment of **both** the web server and the CLI:

```bash
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Keep the value out of your repository and out of Concrete settings, and do not change it afterwards without reconnecting the channel: credentials saved with another key cannot be decrypted.

**Scheduler and task.** Concrete runs scheduled tasks through its scheduler. Run it every minute as the web server user:

```cron
* * * * * cd /path/to/your/project && concrete/bin/concrete concrete:scheduler:run
```

Then open **Dashboard → System & Settings → Automation → Tasks**, and schedule **vera[tag] synchronization** (`veratag_synchronize`) with the cron expression `*/15 * * * *`. The task runs every 15 minutes, and the add-on pulls at most every 45 minutes.

### 3. Connect your vera[tag] channel

1. Open **Dashboard → vera[tag]**.
2. Follow the connection instructions in the [vera[tag] platform](https://vera-tag.com) to obtain the API key for your channel.
3. Complete domain verification under **Settings** as instructed by the platform. The add-on serves the verification resource at `/.well-known/veratag-verify-<token>.txt` itself, without writing into your web root.
4. Save the API key under **Settings**. Saving the key starts the first pull synchronization.
5. Check **General** or **Synchronization** to confirm that the first pull succeeded.

The **Extension setup** section in **Settings** shows whether the encryption key is available, whether the scheduled task ran within the last 30 minutes, and whether the renderer directory is writable.

### 4. Choose your synchronization setup

**Pull synchronization is the standard connection mechanism.** It runs when you save the API key, when you start it manually in the Dashboard, and every 45 minutes through the scheduled task.

For more immediate updates, you can **optionally configure push synchronization** in Settings. When it is enabled and configured, the platform sends authenticated updates to `POST /veratag/v1/push-api/receive`. This endpoint must be reachable from the platform, without redirects.

<details>
<summary><strong>Push returns 401 Unauthorized? The <code>Authorization</code> header must reach PHP</strong></summary>

The platform authenticates each push with `Authorization: Bearer <secret>`. Some web-server, proxy and FastCGI setups drop this header, and the receiver then rejects the request.

For Apache with PHP-FPM, pass it on:

```apache
SetEnvIfNoCase Authorization "^(.*)$" HTTP_AUTHORIZATION=$1
```

For PHP-FPM behind nginx, pass it explicitly:

```nginx
fastcgi_param HTTP_AUTHORIZATION $http_authorization;
```

Behind a reverse proxy, make sure the proxy passes the header on unchanged and never caches push responses.

</details>

### 5. Choose the disclosure language

After the first successful synchronization, **Settings** offers the visitor disclosure language:

- **Visitor-preferred:** follow the languages of the visitor's browser.
- **Site-preferred:** use the locale of the current Concrete page.

In both cases the configured fallback language is used when no suitable translation is available. A disclosure is shown only when its texts are complete in the fallback language.

### 6. Review the result

Use the **Content** page to review synchronized content and disclosure state. On your site, the add-on supplies the disclosure data registered for that page's address, and the vera[tag] render script draws the disclosures for visitors.

![Example of a vera[tag] disclosure displayed on a Concrete CMS site](docs/images/concrete-frontend.png)

If nothing appears, check on the **Content** page that the page URL matches, including `https`, and that the render script was fetched successfully. To inspect the result in the page source, look for the `application/json` element with the id `disclosure-data` in `<head>` and the render script before `</body>`.

---

## How it works

The add-on connects your site to the matching vera[tag] channel. Disclosure information is managed in the vera[tag] platform, synchronized into your database, and used to render the relevant disclosures for visitors.

```mermaid
flowchart TD
    A["vera[tag] platform<br/>Channel & disclosure configuration"]
    B["Scheduled pull<br/>Concrete → vera[tag]"]
    C["Optional authenticated push<br/>vera[tag] → Concrete"]
    D["Concrete CMS add-on<br/>Disclosure records in your database"]
    E["Page request<br/>Match content & language"]
    F["Frontend renderer<br/>Visitor-facing disclosures"]

    A --> B
    A --> C
    B --> D
    C --> D
    D --> E
    E --> F

    classDef platform fill:#002255,color:#fff,stroke:#002255;
    classDef process fill:#F0F6FF,color:#002255,stroke:#99C2FF;
    classDef output fill:#0066FF,color:#fff,stroke:#0066FF;
    class A platform;
    class B,C,D,E process;
    class F output;
```

**Behind the scenes:**

1. **Connect** — An administrator saves the channel API key and configures domain verification.
2. **Synchronize** — The Concrete scheduler periodically runs the add-on's task to fetch disclosure data; an optional authenticated push endpoint accepts platform-originated changes.
3. **Store** — The add-on keeps disclosure and synchronization records in its own database tables.
4. **Resolve** — A listener on `on_page_output` selects the disclosure data for the page address and determines the language according to the configured mode.
5. **Render** — It adds the disclosure data to `<head>` and, before `</body>`, the render script, which the add-on serves from your own origin.

Only successful `GET` page responses with matching disclosures are changed; Dashboard pages, JSON and AJAX requests are left alone. A page must be a complete HTML document with `</head>` and `</body>`, otherwise it is delivered unchanged.

**Disconnecting** under **Settings** asks the platform to remove the push configuration, then deletes the locally stored disclosures, credentials, settings and render scripts. If the platform cannot confirm the removal, the Dashboard tells you. Disconnect **before** you uninstall the add-on, so that the platform is informed.

For further implementation detail, inspect [`src/php/Sync/`](src/php/Sync/) and [`src/php/Serving/`](src/php/Serving/).

---

## Built for transparency

This repository contains the **readable PHP implementation**, the **React/TypeScript admin UI source**, the **compiled assets**, the **public release builder**, and a **version-locked npm dependency graph**.

| What you can inspect | Where |
| :-- | :-- |
| Package registration, routes and event listener | [`controller.php`](controller.php) |
| Database tables and scheduled task | [`db.xml`](db.xml) · [`tasks.xml`](tasks.xml) |
| Dashboard pages | [`controllers/`](controllers/) · [`single_pages/`](single_pages/) · [`elements/`](elements/) |
| Admin API and setup checks | [`src/php/Admin/`](src/php/Admin/) |
| Pull, push and render-script synchronization | [`src/php/Sync/`](src/php/Sync/) · [`src/php/Push/`](src/php/Push/) |
| Frontend delivery | [`src/php/Serving/`](src/php/Serving/) |
| Persistence and credential encryption | [`src/php/Persistence/`](src/php/Persistence/) |
| Communication with vera[tag] | [`src/php/Backend/`](src/php/Backend/) |
| React admin UI and styles | [`src/ui/admin/`](src/ui/admin/) |
| Public, standalone ZIP builder | [`scripts/build-zip-release.mjs`](scripts/build-zip-release.mjs) |
| Third-party dependencies and licenses | [`package-lock.json`](package-lock.json) · [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) |

### Security and service boundaries

- The add-on communicates with the vera[tag] backend over **HTTPS**, at an address fixed when the release is built, and does not follow redirects.
- The API key and the push credential are stored **encrypted** with your `VERATAG_STORAGE_KEY`. Protect that key, your database and their backups.
- Dashboard requests require a signed-in administrator, and changes carry a CSRF token. The push receiver uses a separate credential check and an explicit enable switch.
- The add-on can serve a **publicly reachable verification file** so the platform can verify continued site control.
- Render scripts are stored under `application/files/veratag/render-scripts/`, checked against a checksum before they are saved, and served by the add-on from your own origin.
- An active connection requires the external vera[tag] service. It is **not** a standalone disclosure-management platform.

> **Handling credentials:** Never put real API keys, push secrets, verification tokens, or personal information in screenshots, GitHub issues, pull requests, or example configuration files.

Before deploying, also review the applicable vera[tag] service terms and privacy documentation provided by Kladero GmbH.

---

## Build from source

Want to verify the public source or create your own ZIP? The repository includes everything needed for the **public release build**.

### Prerequisites

- **Node.js 22.12 or newer**, with npm
- An internet connection for the initial npm dependency installation

The ZIP build itself needs neither Composer, PHP nor Docker.

### Build commands

```bash
# Install the exact dependencies from package-lock.json
npm ci

# Optional: lint the React/TypeScript admin UI
npm run lint:ui

# Compile the admin UI and create the ZIP
npm run zip:release
```

**Output**

```text
dist/
└── veratag-concretecms-addon-<version>.zip
```

<details>
<summary><strong>What's inside the generated ZIP?</strong></summary>

```text
veratag/
├── controller.php        # Package controller
├── composer.json
├── db.xml                # Database tables
├── tasks.xml             # Scheduled task
├── icon.png
├── controllers/          # Dashboard page controllers
├── single_pages/         # Dashboard pages
├── elements/
├── src/php/              # PHP implementation
├── assets/               # Compiled admin UI, icons, fonts and logos
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

Extract the `veratag` folder into `packages/`, then continue with the installation as described under [Install the add-on](#1-install-the-add-on).

</details>

<details>
<summary><strong>How reproducible is the release build?</strong></summary>

- `npm ci` installs dependency versions locked in `package-lock.json`.
- The Node.js ZIP writer uses a fixed entry order and fixed timestamps.
- Vite output can still vary with the Node/npm version, operating system, or toolchain environment. Match the original build environment when comparing release hashes.

</details>

### Repository map

```text
.
├── assets/                      # Brand assets, icons, fonts + compiled admin UI
├── controllers/                 # Dashboard page controllers
├── single_pages/                # Dashboard pages
├── elements/
├── docs/                        # Changelog and README images
├── scripts/                     # Standalone public release builder
├── src/
│   ├── php/                     # Add-on implementation (PHP)
│   └── ui/admin/                # React + TypeScript + Vite
├── controller.php               # Package controller
├── db.xml · tasks.xml           # Database tables and scheduled task
├── composer.json                # Composer package definition
├── package.json                 # Build scripts and add-on version
├── package-lock.json            # Locked npm dependency graph
├── LICENSE
├── TRADEMARKS.md
└── THIRD_PARTY_NOTICES.txt
```

---

## FAQ

<details>
<summary><strong>Is a vera[tag] account required?</strong></summary>

Yes. The add-on connects a Concrete CMS site to a channel on the external vera[tag] platform. You need the relevant channel and API key to synchronize disclosures.

</details>

<details>
<summary><strong>Do I need to enable push synchronization?</strong></summary>

No. Pull synchronization runs independently. Push synchronization is an optional mechanism for receiving platform changes more directly.

</details>

<details>
<summary><strong>Do disclosures update automatically?</strong></summary>

Yes, once the scheduler cron entry is in place and the `veratag_synchronize` task is scheduled. The add-on pulls the disclosures every 45 minutes. Push updates arrive without it, once push is enabled and configured.

</details>

<details>
<summary><strong>Why are some disclosures not shown?</strong></summary>

A disclosure appears only when it is mapped to the current page, has a usable configuration and render script, and its texts are complete in the fallback language. The **Content** page shows the state of each item.

</details>

<details>
<summary><strong>Does the add-on change my content?</strong></summary>

No. It adds disclosure data and the render script to the delivered HTML; your pages and blocks are not modified.

</details>

<details>
<summary><strong>Does my Concrete CMS server need Node.js?</strong></summary>

No. The admin UI ships already compiled. Node.js is only needed to rebuild it from source.

</details>

<details>
<summary><strong>The vera[tag] entry is missing in the Dashboard. Why?</strong></summary>

Check that the `veratag` package is installed under **Dashboard → Extend Concrete**, and that your user may access the Dashboard pages. Clear the cache under **Dashboard → System & Settings → Optimization → Clear Cache** after installing.

</details>

<details>
<summary><strong>What happens if my add-on version is no longer supported?</strong></summary>

The admin UI checks compatibility with the vera[tag] backend. When the backend reports an unsupported version, the add-on shows an update-required screen instead of the normal pages.

</details>

---

## Contributing and reporting issues

Source transparency is an important part of vera[tag]. You can inspect the implementation, reproduce the release build, and use this repository to discuss code-level issues or potential improvements. Please [open an issue](https://github.com/kladero-official/veratag-concretecms-addon/issues) for bug reports. See [`docs/CHANGELOG.md`](docs/CHANGELOG.md) for release notes.

For a useful report, include your Concrete CMS and PHP versions, the vera[tag] add-on version, the affected screen or feature, and steps to reproduce the problem. **Redact all credentials and personal data.**

**Security issues:** Please report suspected vulnerabilities privately to Kladero GmbH through the [official company website](https://kladero.com), rather than publicly disclosing exploit details in an issue.

## Licensing and trademarks

The Concrete CMS add-on is published under the **GNU General Public License, version 2 or later**. See [`LICENSE`](LICENSE) for the complete license text. Concrete CMS itself is a separate product with its own license.

Additional details:

- [`THIRD_PARTY_NOTICES.txt`](THIRD_PARTY_NOTICES.txt) lists relevant third-party components and their licenses.
- [`TRADEMARKS.md`](TRADEMARKS.md) explains the trademark and branding status of **vera[tag]** and **Kladero**.
- The add-on is an integration with the separately operated vera[tag] service. Publishing the add-on source does not mean that the service itself is part of this repository.

---

<div align="center">
  <img src="docs/images/vera-tag-wordmark.svg" alt="vera[tag]" width="155">
  <p><strong>Content transparency, connected.</strong></p>
  <p>
    Developed and maintained by <a href="https://kladero.com"><strong>Kladero GmbH</strong></a>.<br>
    <a href="https://vera-tag.com">vera-tag.com</a>
  </p>
</div>
