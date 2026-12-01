# AGENTS.md — noerd/content

Contributor notes for humans and AI agents working on the content package. The rules for building
WITH noerd come from the `noerd/noerd` Boost guideline and skills; the package rules are in
`resources/boost/guidelines/core.blade.php`. Both are rendered into the host project's agent files
by `php artisan boost:update` (add `noerd/content` to the `packages` array in `boost.json`).

## What this package is

The contents of every module, without the CMS: the document editor (Tiptap bundle), elements,
Content Collections, the content languages and the field type `content`. noerd/cms (the website)
and the modules (UKI messages and intranet, the shop texts of Liefertool, the legal texts of
commerce) build on it.

## Layout

- `src/Models/` (`Content`, `ContentElement`, `ContentLanguage`, `ContentCollection`,
  `ContentCollectionRow`), `src/Concerns/` (`ExtendsContent`, `KeepsOneDefaultLanguage`),
  `src/Contracts/` (`LanguageList`, `OwnsContentCollections`), `src/Services/`
  (`ContentDocumentService`, `ContentCollectionService`, `ContentRenderer`,
  `ContentElementEditorService`), `src/Support/` (registries, languages, `ContentText`,
  `ContentFields`, `MediaValues`, `RichTextValues`, `SafeUrl`, `AssetManifest`), `src/Traits/`
- `resources/views/components/` — Livewire/Blade components, namespace `content::`;
  `elements/rich-text.*` is the running text
- `resources/js/` + `resources/css/content-editor.css` — the editor bundle; build with
  `npm ci && npm run build` inside the package and commit `dist/build` AND `package-lock.json`
- `app-configs/setup/` — the content language screens (the installed copy lives in the host's
  `app-configs/setup/` — change both)
- `config/content.php`, `database/migrations|factories/`, `tests/`, `resources/lang/de.json`

## Working on the package

- Tests: `php artisan test --compact app-modules/content/tests` inside a host, or standalone with
  `composer install && vendor/bin/pest` (Testbench + sqlite). Never assume the CMS is installed
- Keep it independent: no `Noerd\Cms\` / `Noerd\Website\`, no `cms_` table in its code
  (`ModuleBoundaryTest`). What the website needs is registered by the CMS (language list, owner
  key `cms.page`, default element type)
- Format from the host root with an explicit path: `vendor/bin/pint app-modules/content`
- When a feature changes: update the tests, `resources/lang/de.json`, the guideline and this file

## Release

- Tagging a version requires the `composer.json` `"version"` field to equal the tag in the tagged
  commit. A pushed tag is immutable.
