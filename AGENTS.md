# AGENTS.md

Marketing website for **Habitat** (habitat.sk), a Slovak architecture studio that designs passive houses.
It is a static **Astro 5** site in two languages, Slovak (`sk`, the default) and Czech (`cz`). A small set of
**PHP** scripts runs on shared hosting for the contact and newsletter forms and for deployment.

`README.md` (in Slovak) is the content-editing manual for non-developers who edit files through the GitHub
web UI. Keep it accurate when you change content structure or data fields. `README_dev.md` is mostly the
Astro starter text, plus the list of GitHub secrets.

## Commands

```sh
npm install
npm run dev        # dev server at http://localhost:4321
npm run build      # static build into dist/, then copies php/ into dist/php/
npm run preview    # serve dist/
node scripts/check-form-actions.mjs   # after a build: checks every <form action="/..."> points at a real file in dist/
```

There are no tests, linter or CI checks beyond the build. **Verify changes with `npm run build`**: content
schema errors, broken `getStaticPaths` and missing images fail there. Prettier is installed, but there is no
config and no script for it, so don't reformat files you aren't otherwise changing.

## Layout

```
src/
  pages/            routes (file-based). SK at the root, CZ mirrored under pages/cz/
    index.astro, cz/index.astro                   homepage (each language is a separate hand-written file)
    projekty/[...slug].astro, cz/projekty/...     project detail pages
    blog/[...slug].astro, cz/blog/...             blog post pages
    konfigurator/, cz/konfigurator/               "Habitat Konfigurátor" landing page, with its own gallery/ folder
    archicheck/                                   "Archicheck" landing page (SK only)
    [...slug].astro                               legal pages from the `pages` collection (both languages)
    404.astro
    test_hero_multiple_images.astro               test page for the Hero slideshow (it does get deployed)
  layouts/Layout.astro            shared shell: topbar, main menu, footer, contact modal, GTM, Silktide cookie banner, app.js
  layouts/LayoutMarkdownPage.astro
  components/                     Astro components (Hero, Gallery, Slides*, Service(s), Card*, Modal*, Blog*...)
  content/config.ts               zod schemas for the `projects`, `blog` and `pages` collections
  content/projects/<id>/          index.sk.md, index.cz.md, data.json, gallery/
  content/blog/<id>/              index.sk.mdx, index.cz.mdx, data.json, gallery/
  content/pages/                  <name>.sk.md / <name>.cz.md (privacy and cookie policies)
  utils/contentAugmentation.ts    loads collections per language, merges data.json, picks header image, slugifies
  utils/imageUtils.ts             processGalleryImages() for landing-page galleries
  i18n/sk.ts, i18n/cz.ts          UI strings (flat "namespace.key" maps); i18n/utils.ts has the helpers
  data/tags.ts                    allowed project tags; also drives the zod enum
  styles/app.css                  one ~12k-line compiled stylesheet (Foundation-based, carried over from the old site)
public/assets/                    fonts, favicons, static images, Silktide cookie consent, js/app.js
php/                              copied verbatim into dist/php/ at build time
.github/workflows/deploy.yml      build and deploy on every push to main
.github/scripts/deploy.cjs        hash-diff sync client used by the deploy
docs/superpowers/specs/           design specs for earlier features
```

## How content works

- **Projects and blog posts** are one folder per entry. The language is in the file name (`index.sk.md`,
  `index.cz.md`). `getAugmentedContent(collection, locale)` in `src/utils/contentAugmentation.ts` is the only
  supported way to load them. It does the following:
  - keeps only entries for that locale (matched by the `.sk.md(x)` / `.cz.md(x)` suffix)
  - shallow-merges the folder's `data.json` **under** the frontmatter, so frontmatter wins. Shared,
    language-independent fields go in `data.json` and translated fields go in frontmatter
  - picks the header/thumbnail image from `gallery/`: `headerImageName` if set, otherwise the
    `headerImageNumber`-th image (1-based, numeric-aware sort by file name). It generates the responsive
    `image`/`imageSet`/`imageThumb`/`imageThumbSet` with `astro:assets` `getImage`
  - takes `title` (which may contain `<br/>`) and keeps the raw version as `titleBreak` and a tag-stripped
    version as `title`
  - sets the URL slug: the frontmatter `slug` if given, otherwise `slugify(title)`. Czech files normally set
    their own `slug`
  - sorts by `order` ascending, then `date` descending
- `otherProjects` and `otherBlogPosts` refer to other entries by **folder name** (`data.dir`), not by slug.
- New schema fields must be added to `src/content/config.ts`. Mark them `.optional()`, because data.json is
  merged in after validation and most fields can live in either place.
- Project `tags` must be keys of `projectTags` in `src/data/tags.ts`. Their labels come from i18n
  `tags.<key>`.
- Blog MDX can use `![](gallery/N.webp)` and `<BlogImageRow>...</BlogImageRow>`.
- Landing pages (`konfigurator`, `archicheck`) keep their images in a sibling `gallery/` folder and load them
  with `processGalleryImages` in `src/utils/imageUtils.ts`.

## i18n

- `astro.config.mjs` i18n: `defaultLocale: 'sk'`, `locales: ['sk','cz']`, `prefixDefaultLocale: false`.
  Components read the language from `Astro.currentLocale`.
- The language code is **`cz`**, not `cs`, in routes, file suffixes and code. Only `<html lang>` is mapped
  separately in Layout.astro.
- UI strings: `useTranslations(lang)` returns `t('key')`, which falls back to SK. Keys are typed from
  `sk.ts`, so **add every new key to both `sk.ts` and `cz.ts`**. `getTranslationNamespace(lang, 'ns')` turns
  dotted keys into a nested object (used for the cookie banner config).
- Localized links: `const path = await useTranslatedPath(lang)`, then `path('/projekty/foo')`. It imports
  every page module and calls its `getStaticPaths()` to map slugs between languages. **This is why every
  dynamic route's `getStaticPaths` must return `props.id`, `props.lang` and `props.fullPath`.** Follow the
  existing `[...slug].astro` files when you add a route.
- There is no automatic page mirroring. A new page or a homepage change usually has to be made twice
  (`src/pages/...` and `src/pages/cz/...`).
- The language switcher is behind the build-time constant `SHOW_LANGUAGE_SWITCHER` (vite `define` in
  `astro.config.mjs`). It is currently `false`.

## Frontend specifics

- The styling and interactive behaviour (Foundation menus and modals, Swiper sliders, Fancybox lightbox,
  smooth scroll) come from the **prebuilt** `public/assets/js/app.js` (jQuery, Foundation, Swiper) and
  `src/styles/app.css`. These were inherited from the previous site and there is no source or build pipeline
  for them in this repo. `app-unminified.js` (untracked) is a prettified copy for reading only. Prefer small
  `<script is:inline>` or component styles over editing the minified bundle.
- Markup must keep the class names and `data-*` attributes that app.js and app.css expect (`data-open`,
  `data-toggle`, `data-smooth-scroll`, `swiper--*`, `grid-x`/`cell`, etc.).
- Astro does not interpolate `{...}` inside `<script>` bodies. Pass frontmatter values with
  `define:vars` (see the Silktide config in Layout.astro).
- `compressHTML: false` is set on purpose, so that view-source stays readable.

## Forms and PHP

- `php/inc/post.php` handles the contact form (PHPMailer over SMTP, sent to `info@habitat.sk`) and the
  newsletter signup (Ecomail API). Forms must post to **`/php/inc/post.php`**. After touching forms, run
  `scripts/check-form-actions.mjs`.
- Bot protection: `src/components/FormProtection.astro` must be inside every form that posts to `post.php`
  (honeypot, fill time, Turnstile widget). `php/inc/form-protection.php` checks it, plus a per-IP limit.
  Turnstile is off until the GitHub secrets `TURNSTILE_SITE_KEY` (build) and `TURNSTILE_SECRET_KEY` (PHP) are
  set. **Set both together**: the secret key alone would reject every submission.
- `php/inc/config.php` is generated at deploy time from `config.php.template` with secrets. It is
  gitignored, so **never commit it or put secrets in the template**.
- `php/vendor/` is committed (composer: phpmailer, ecomail). CI also runs `composer install`.
- `php/hash-files.php` and `scripts/generate-lftp-script.mjs` belong to the older lftp-based deploy, which is
  now commented out in the workflow.

## Deployment (push to `main` deploys to production)

Every push to `main` builds the site and deploys it to habitat.sk within a minute or so. There is no
staging. The steps are:

1. `npm run build`, `composer install` in `php/`, then generate `dist/php/inc/config.php` from secrets.
2. lftp uploads `sync-files.php` and `config.php` to the host first. This is the bootstrap for the sync
   endpoint.
3. `node .github/scripts/deploy.cjs dist https://habitat.sk/php/sync-files.php <token>`. It GETs a
   path→sha1 manifest of the **whole web root**, sends the changed files as a base64 zip in a JSON POST,
   along with a list of files to delete, then fetches the manifest again to check the result. Requests use a
   browser User-Agent and JSON (not multipart) to get past the host's WAF, and retry on 429/5xx.

**Anything on the server that is not in `dist/` is deleted.** Every file that must exist in production
has to come out of the build (`public/`, `src/`, or `php/`). Deploy failures must exit non-zero so that
GitHub Actions shows them as failed.

Note: the repo-root `.htaccess` (redirects, clean URLs, `ErrorDocument 404`, caching) is not under
`public/`, so it does not end up in `dist/`. Check how it is deployed before you rely on changes to it. The
open TODO "404 nastavit v htaccess" is related.

## Conventions

- Commit messages are short, often `fix: <file or area>: <what was broken>`. Slovak or English are both
  fine.
- Content folder names and URL slugs are ASCII kebab-case Slovak. Gallery image names may contain spaces and
  diacritics; keep them working.
- Code comments and identifiers are mostly English, and content data fields are Slovak (`lokalita`,
  `vykurovanaPlocha`, `pocetIzieb`...).
- `TODO` in the repo root is the owner's informal task list.
