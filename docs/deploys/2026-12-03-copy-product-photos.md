# Release 2026-12-03 — optional: copy postimg / ImgBB product and dish photos onto our own server

Use with `docs/DEPLOY_RUNBOOK.md`.

| | |
|---|---|
| Deploys | `main` at the commit that adds this file (`git log -1` in runbook step 1) |
| Live before | `60bd1022` (2026.12.02.3, how-to videos address) |
| Full test suite | passed 5,366 of 5,366 (local, 2026-12-03, `paratest --processes=2`); known failures only: none; 6 new tests (`CopyRemoteImagesTest` products / dishes / optional / `--only` / failed download / re-upload, `BulkAddProductsTest` seller sheet re-upload) |
| Composer | composer.lock changed: **no** |
| Migrations | **none** |
| Front-end build (steps 6–7) | **no** (no views, CSS or JS changed; skip 6–7) |
| Scheduled commands | none new (the copy is never automatic) |
| Version | `VERSION` bumped to `2026.12.03.1` |

## Why (owner 2026-12-03)
Bulk products and restaurant ("hotel") menus are added from a sheet with photo links from postimg.cc
(`https://i.postimg.cc/...jpg`). The links work, but every photo is fetched from a second, overseas server at its
original size. Copying them onto 1CallFix, shrunk to the size the app shows, makes them load faster and stops
depending on a free host. Owner: "make sure it's optional and not mandatory".

## What's in it (plain words)
- `php artisan images:copy-remote` (from 2026-11-07, services and categories, ImgBB) now also covers:
  - **shop products** (admin Products → Import, the seller's products sheet): shrunk to 1000 × 1000;
  - **restaurant menu dishes** (products of a food store): shrunk to 800 × 800;
  - **postimg links** (`i.postimg.cc`) as well as ImgBB (`i.ibb.co`).
- **Optional, nothing changes on its own**: postimg / ImgBB links keep working as they are. The command is a dry
  run unless `--apply`, and runs only when someone chooses to run it. `--only=products` (or `services`,
  `categories`, `subcategories`, comma separated) copies just those.
- A product's own uploaded photos and the order of its photos are kept; a photo that cannot be downloaded is
  reported and that product left as it is. Every change goes to `storage/app/image-moves/<time>.json`;
  `--undo=<that file>` puts the links back.
- Our copy is named after the link, so a sheet uploaded again with the old postimg link (admin import or seller
  sheet) keeps our copy and does not ask for approval again.
- Hotels (rooms), halls, homes, vehicles and rent items have no bulk sheet: their photos are uploaded in the app and
  already shrunk, so they are not part of this.

## Step 5 — migrations that must be pending
- none

## Step 10 — scheduled commands that must be listed
- none new

## Browser checks after deploy
- Nothing visible changes until the command is run. A shop product page and a restaurant page still show photos.

## Only if the owner wants the copy (any time after the deploy)
1. Fresh backup: mysqldump to `~/backups/pre-photo-copy-<timestamp>.sql` (check size and "Dump completed").
2. `php artisan images:copy-remote --only=products` (dry run): read "Would move: N of M pictures" and the
   "not copied" lines.
3. `php artisan images:copy-remote --only=products --apply`; note the undo file it prints.
4. Four-phase cache clear (cached pages may still hold the old links).
5. Check a shop product and a dish: photos show, and their address is on 1callfix.com, not postimg.
