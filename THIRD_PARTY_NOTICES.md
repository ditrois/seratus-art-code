# Third-party attribution and license scope

Original Ditrois contributions and the original numeric Seratus mark are offered
under [MIT](LICENSE). This does not transfer ownership of inherited code, relicense
dependencies, grant third-party trademark rights, or authorize publishing the
private repository/history. Preserve the following upstream notices.

## Laravel-Brive template — MIT declaration

Source: Erik Wibowo and Laravel-Brive contributors,
[erikwibowo/Laravel-Brive](https://github.com/erikwibowo/Laravel-Brive).
The reviewed master commit is `b7f6cd9a1f5b56ef6b47b6f4a8133301adc22192`;
[composer.json, line 6](https://github.com/erikwibowo/Laravel-Brive/blob/b7f6cd9a1f5b56ef6b47b6f4a8133301adc22192/composer.json#L6)
declares MIT. Seratus shares the upstream initial commit
`f2f1ae3e5c5da8f8d2bc5242b06ce9c37795f65c` from December 2022 and inherits portions
of this template. Retain credit to its authors and the underlying Laravel/Breeze
authors; do not describe the whole inherited application as originally by Ditrois.

There was no separate LICENSE file on the reviewed master/dev trees; the README's
license badge referred to Laravel framework. GitHub licenseInfo=null does not
negate the Composer declaration. We record its exact source rather than invent an
upstream copyright statement or claim to have obtained written permission. The
standard MIT terms are retained in [licenses/MIT.txt](licenses/MIT.txt). Final
public-export review must consider the scope of inherited contributions; no
private history or third-party illustration receives blanket clearance here.

## Inherited code and UI components

| Component | License / notice |
|---|---|
| Laravel framework and Laravel Breeze stubs | MIT, Copyright Taylor Otwell; [notice](licenses/laravel-MIT.txt). |
| Heroicons, including InboxIcon and ShieldCheckIcon replacements | MIT, Copyright 2020 Refactoring UI Inc.; [notice](licenses/heroicons-MIT.txt). |
| Headless UI | MIT, Copyright 2020 Tailwind Labs; [notice](licenses/headlessui-MIT.txt). |
| Vue, Inertia, Floating Vue, lodash and other npm dependencies | Retain each package's own license/copyright, as recorded in lockfiles and generated bundle notices. Do not substitute this application's MIT notice for theirs. |

The Heroicons notice was verified at locked version 2.0.15, source commit
`e9cf3d4adbc32e1c4fc14a2622405086ff876867`; Headless UI Vue 1.7.9 at
`fc908a1034fdda4a6d6a7746e76d7bd9d53d7414`. Vite generates
`assets/third-party-licenses.md` with each client/SSR build. That file is a
distribution notice, not proof that every component is MIT. The root private
npm package remains private and must not be published to npm automatically.

## PHP dependencies and PDF fonts

`composer.lock` and `package-lock.json` are the version/declared-license inventory.
Dependencies are installed separately, not copied into a proposed source export.
Keep their full notices with any distribution of vendor code or binaries.

- dompdf/dompdf 3.1.6: LGPL-2.1; see its LICENSE.LGPL.
- dompdf/php-font-lib 1.0.2: LGPL-2.1-or-later; see its LICENSE.
- dompdf/php-svg-lib 1.0.2: LGPL-3.0-or-later; see its LICENSE.
- nette/schema and nette/utils offer a choice including BSD-3-Clause; their
  license.md states “either”. Do not interpret the alternative GPL metadata as
  forcing all original application code to GPL or remove the package notice.
- caniuse-lite is CC-BY-4.0 and mdn-data is CC0-1.0 (development dependencies).
  Respect their terms when their material is actually distributed.
- PDF templates use DejaVu Sans supplied by dompdf. Keep dompdf's font notices
  with any redistributed font files; the original Arial placeholder was removed.

## Replaced or omitted artwork

The prior Laravel logo/favicons and the two unDraw illustrations are not part of
the candidate tracked application. New branding is an original simple numeric
mark; decorative graphics use the MIT Heroicons package, not copied unDraw paths.
Old local PNG/ICO copies are retained privately and ignored, not exported.

The former no-data and avatar illustrations matched unDraw no_data_re_kwbl and
male_avatar_g98d. [unDraw's custom license](https://undraw.co/license) is not MIT;
their removal does not grant rights to relicense old copies or private history.
Legacy remote template screenshots/welcome pages are omitted. No Laravel
trademark permission or affiliation is claimed by the Seratus branding.

Nunito was previously requested from Google Fonts and is OFL-1.1 (The Nunito
Project Authors). No Nunito font files were in the application source. The
candidate uses system fonts and no longer requests or distributes that font;
if reintroduced, include the applicable OFL notice rather than calling it MIT.

## Publication boundary

Licensing this code is not repository publication, secret sanitization, a
deployment approval, or a guarantee about every historical asset. The original
private Git history contains sensitive data and must remain private. A future
code-only repository needs a fresh selected tree/history, rights/asset review,
notices, synthetic fixtures, CI without secrets/deployment and explicit owner
approval. Keep all third-party exceptions and attributions with that export.
