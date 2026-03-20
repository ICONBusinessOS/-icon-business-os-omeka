# ICON BusinessOS — Omeka Classic Silo Plugin

> Connects your Omeka Classic digital collections site to the ICON BusinessOS autonomic nervous system.

## What This Plugin Does

Turns your Omeka Classic site into a **silo node** in the BusinessOS fleet. Tailored for cultural heritage and digital collections institutions.

### Capabilities
- **System Resources**: disk, memory, CPU, PHP, database
- **Security Scanning**: file integrity (SHA-256 baseline), failed logins
- **Content Intelligence**: item/collection/exhibit inventory, publishing velocity, media storage, metadata richness (element texts)
- **Phone Home**: push composite health to fleet master on cron interval

### REST Endpoints
| Endpoint | Auth | Description |
|----------|------|-------------|
| `/api/icon/v1/heartbeat` | Yes | Full silo health (v2.3 contract) |
| `/api/icon/v1/resources` | Yes | Server resource metrics |
| `/api/icon/v1/security` | Yes | Security scan summary |
| `/api/icon/v1/content` | Yes | Content intelligence (items, collections, exhibits, files) |
| `/api/icon/v1/status` | No | Liveness check (fleet discovery) |

## Installation

1. Copy `IconBusinessOs` folder to `plugins/`
2. Activate in **Admin → Plugins**
3. Click **Configure** to enter your Tenant ID
4. Register with the fleet master

## Requirements
- Omeka Classic 2.6+
- PHP 7.4+
- cURL extension

## Content Signals (Omeka-Specific)
Unlike WordPress/Drupal which track posts and pages, Omeka signals focus on:
- **Items**: total, public/private, recently added (7d/30d), velocity trend
- **Collections**: count
- **Exhibits**: count (if ExhibitBuilder active)
- **Files**: count + total storage
- **Element Texts**: metadata richness (Dublin Core, custom elements)

## License
GPL v2 or later
