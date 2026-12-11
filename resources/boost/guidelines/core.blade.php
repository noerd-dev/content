## Content Module

noerd/content (Composer package `noerd/content`, namespace `Noerd\Content`, Livewire/view namespace
`content::`) holds the contents of every module: a Notion-like document editor (running text with
elements), the elements, Content Collections, the content languages and the field type `content`.
It is a SUPPORT package — no tenant app, no navigation of its own; its only screens are the content
languages in the setup. It works WITHOUT the CMS (`Noerd\Cms\` and `Noerd\Website\` are forbidden in
its `composer.json` boundary): noerd/cms builds the website on it. The framework rules come from the
`noerd/noerd` guideline — this block only adds what is specific to this package.

### Contents

- `Noerd\Content\Models\Content` (`contents`, `BelongsToTenant`, NO object read guard — permissions
  are checked on the record the content belongs to) carries `type` (a `ContentTypeRegistry` key),
  `name` (language map) and the elements (`ContentElement`, `content_elements`: `content_id`,
  `element_key`, `sort`, `data`). Deleting a content deletes its elements THROUGH THE MODELS, so
  their Content Collections go too
- A content belongs to a record in ONE of two ways:
  - EXTENSION — the record IS a content (an intranet page, a website page, a company message): an
    extension table with `tenant_id` + `content_id` (unique) whose model uses
    `Noerd\Content\Concerns\ExtendsContent` and implements `contentType()`. The content is created
    on `creating`, `name` reads and writes like a column, `elements()` goes through the content,
    `replicate()` gives the copy a content of its own with copied elements AND copied Content
    Collections, the content goes with the record. Lists search and sort the name through
    `scopeWhereContentNameContains()` / `scopeOrderByContentName()` (`Traits\ListsContentRecords`)
  - FIELD — the record HAS several texts (the legal texts of a shop): field type `content` (below);
    the content names its record (`owner_type` = morph class, `owner_id`, `owner_field`)
- Register every type in the owning provider's `boot()`:
  `app(ContentTypeRegistry::class)->register(key:, label:, modelClass:, detailRoute:, detailComponent:, languageSource:, elements:)`.
  `modelClass` is the extension model or the model whose field holds the content.
  `Content::extension()` answers the record (the owner for a field content), `recordUrl()` its
  screen. `elements:` names what the document may hold besides its running text: every element
  serving the type (`true`, default), NONE (`false` — the Markdown editor of a legal text:
  headings, lists, links, quotes) or an allowlist of element keys
- `languageSource:` names the languages of the document: `ContentLanguageSource::Content`
  (default — the tenant's CONTENT languages) or `ContentLanguageSource::Cms` (the website
  languages). noerd/content knows no website: the CMS provides that list through
  `app(LanguageLists::class)->provide(ContentLanguageSource::Cms, new CmsLanguageList())`
  (`Contracts\LanguageList`); without it the source answers the content languages. Never the
  admin panel's languages (`SetupLanguage`)

### Content languages

- THREE language lists per tenant, which may, but need not, match: the admin panel's
  (`SetupLanguage`, core), the CONTENT languages (`ContentLanguage`, `content_languages` — the
  languages texts are written in, of THIS package) and the website's (noerd/cms). Never derive one
  from another in code
- `ContentLanguage` keeps exactly one default (`Concerns\KeepsOneDefaultLanguage`); every new tenant
  starts with `en` (default) and `de` (`Tenant::created`). Managed in Setup → Administration →
  "Content Languages" (`content::content-languages-list` / `content-language-detail`, routes
  `content.languages` / `content.language.detail`, admin-only; YAML in `app-configs/setup/`, both
  copies). `Support\ContentLanguageCodes` resolves them (`active()`, `activeFor()`, `defaultFor()`,
  `names()`, `known()`, `isLanguageMap()` — the ONE "is this a language map?" rule;
  `recognise($key, fn)` adds codes another list stores, e.g. the website's)
- A type written in the content languages brings its own switch above the editor
  (`content::content-language-switcher`, `source:` names another source). It writes the session's
  editing language (`selectedLanguage`), which the core's translatable inputs read
- A content language is WRITTEN or TRANSLATED (`is_translated`, switch "Translate automatically",
  never the default language): nobody writes in a translated one — the editor, its language switch
  and every form offer `ContentLanguageSource::writingCodes()`, readers `codes()` / `resolveFor()`.
  The switch exists only while a module binds a translator (below)
- The picklist `contentLanguageOptions` lists the tenant's content languages (for a
  record that names one of them)
- Reading follows the type's source: `ContentLanguageSource::resolveFor($tenantId, $wanted)` — the
  wanted language when offered, else the default one

### Translations

- `ContentTranslation` (`content_translations`: `content_id`, `owner_type` content |
  content_element | content_collection_row + `owner_id` + `field` = ONE text, `language`, `text`,
  `source_hash` of the original it was made from, `is_manual`). The language maps of the records
  keep only what people wrote; a translation lives nowhere else
- `Services\ContentTranslations` is the ONE place that reads and writes the table: `sync($content,
  ?$languages)` has only missing and outdated texts translated and drops the rows of deleted texts,
  `reader($model, $language)` answers the translations of a content to whoever renders it (a row
  counts only while its hash matches the original — else the reader gets the ORIGINAL, text by
  text), `correct()` / `translateAgain()` for people, `isComplete()`, `languagesOf()`. A correction
  (`is_manual`) stays until its original changes; what somebody wrote in a language before it
  became a translated one is taken over as a correction. `Content::localizedName($language)`,
  `ContentRenderer` and `ContentText` already read through it — never query the table by hand.
  `Services\ContentTexts` names the texts (the `translatable*` fields of the element YAML and of the
  row schemas)
- This package knows no AI: a module binds `Contracts\ContentTranslator` (`languagesFor()` = the
  languages this content is needed in, `translate()` = key → text, a rejected text left out;
  `TranslationUnavailableException` = the job fails without a retry, `content:translate` tries again later — its message is a translation key
  shown in the dialog, `lastFailure()`). Without a binding every language is
  a written one and nothing below exists
- `Observers\TranslatedContentObserver` queues `Jobs\TranslateContent` (unique per content, delayed)
  on every save of a content, element or entry; switching a language on queues
  `TranslateTenantContents`. `content:translate {--tenant=} {--language=} {--fresh}` queues what is
  missing (hourly while a translator is bound; `--fresh` translates everything again, corrections
  by hand INCLUDED)
- The dialog `content::content-translations-modal` (arguments `contentType`, `recordId`) shows
  original and translation side by side; reading and writing follow the permissions on the RECORD.
  A module opens it with an `actions:` entry of its detail YAML

@verbatim
### Document editor

- ONE document: running text and elements in between (H1–H3, bold, italic, lists, quote, link,
  Markdown input rules, `//` opens the insert menu). The running text between two elements is the
  element `rich_text` (YAML `pickable: false`, field `text`); the structure is shared by every
  language, the running text is per language
- A detail uses `Traits\EditsContentDocument` (`editableContent()`, `contentDocumentType()`),
  renders `<x-content::content-document :config="$this->contentDocumentConfig()" />` inside
  `@assets <x-content::editor-assets /> @endassets`, and calls
  `persistContentDocument($record->ownContent(), $record)` at the end of `store()`. It writes ONLY
  into the record's own content and throws `Exceptions\ForeignContentException` otherwise; every
  write path checks `canSaveObject()` itself
- The draft (`contentDocumentDraft`, `{language, sections}`) is untrusted:
  `Services\ContentDocumentService::apply()` matches sections by `uid`, accepts an element only with
  a key the type offers (or the document holds), reduces data to the YAML fields, sanitizes all
  HTML, accepts only codes of the type's source (`editableLanguageCodes()`), at most `MAX_SECTIONS`
  sections and `MAX_TEXT_LENGTH` characters per value; `persist()` writes the rows
- The JavaScript is THIS package's bundle (Tiptap 3, `resources/js/`, Alpine `contentDocumentEditor`,
  CSS classes `content-doc*`, `npm ci && npm run build` in the package — commit `dist/build` and
  `package-lock.json`), served by the route `content.asset` (`/content-assets/{file}`, only files of
  the manifest); `npm run dev` writes `public/vendor/content/hot`. Field renderers of the inline
  element form live in `resources/js/document/fields.js`
@endverbatim

### Elements

- Blade + YAML pairs in a module's `resources/views/components/elements/` (kebab file → snake
  key); `Support\ElementDirectories` is the ONE place the folders are found, plus
  `config('content.elements_path')`. An element YAML names the types it serves (`contentTypes:`);
  without it the element serves `config('content.default_element_types')` (empty here — the CMS
  adds `cms.page`)
- `Helpers\FieldHelper` (`getElementFields()`, `getAllElementsGrouped($contentType)`,
  `flattenFields()`), `Support\MediaValues` (image fields store the MEDIA ID, the URL is resolved on
  the way out), `Support\RichTextValues` (rich text sanitized on output), `Support\SafeUrl`,
  `Traits\HandlesImageFields`
- A field `type: media` holds any file of the library (PDF, video) as its MEDIA ID, narrowed by an
  optional `extensions:` list (checked by the server, `ContentDocumentService::acceptDraftData()`).
  It reaches the element template as the id — NOT resolved: the frontend decides who may open the
  file and under which address (UKI: `PortalContent`). Name and extension are read off
  `MediaResolverContract::getRelativeUrl()`, so this module needs no media package
- `Services\ContentRenderer` (`Traits\RendersContentElements`) prepares the elements of a content
  for any frontend: `processPageElements($content, $language)` (localized, images resolved, rich
  text sanitized, Content Collection entries merged in under their field) and
  `getComponentMapping()` (element key → `{namespace}::elements.{file}`). A text left empty in the
  reader's language counts as not translated — they read the default one, like in `ContentText`; the
  CMS's website renderer shares the trait but keeps an empty text empty (`isTranslated()`)
- `Support\ContentText::markdown($content, $withName, $language)` / `plainText()` are the readable
  text of a content (the text fields of every element and one line per Content Collection entry) —
  the text of a push message, an SMS, a search index. Never read element data by hand for that

### Content Collections

- The repeatable entries of an `elementCollection` field — an element with five work days of a
  shift plan, the slides of a slider: `Models\ContentCollection` (`content_collections`: one per
  owner + field, `owner_type` = a key of `Support\ContentCollectionOwners` — never a class name —,
  `fields` = the row schema copied from the owner's definition) and `Models\ContentCollectionRow`
  (`content_collection_rows`: `sort`, `is_active`, `data`)
- An owner implements `Contracts\OwnsContentCollections` (tenant, owner name, the SERVER-SIDE field
  definition, languages, who may read and write) and is registered under a stable key in its
  provider: noerd/content registers `content_element` and `content_collection_row` (a row may own
  collections), noerd/cms `cms.page`. An element decides permissions on the record of its content
- `Services\ContentCollectionService` is the ONE write path: `ensure($owner, $field)` (schema from
  the owner, never from the browser), `importItems()`, `persistRow()`, `duplicateRow()`,
  `copyOwned()`, `copyElementCollections()`, `deleteOwned()`, `rowsData()` / `entriesOf()`
  (active rows, images resolved, rich text sanitized), `count()`. Everything names the owner's
  tenant itself (headless-safe)
- Screens without a route (`content::content-collection-field` — the field type, count + "Manage";
  `content-collection-rows-list`; `content-collection-row-detail`) resolve the collection from a
  LOCKED id within the tenant scope and ask the OWNER in `mount()` and every action. A form names
  its owner key through `contentCollectionOwnerType()`, else the key of its `$detailModel`

### Field type `content`

- Several texts of one record: a nullable `{x}_content_id` column per text and, in the YAML,
  `type: content` + `contentType: {type}` (`name: detailData.{x}_content_id`). Rendered by
  `content::content-field`: the document editor as draft state; once the hosting detail saved its
  record it dispatches `detailStored-{host}` (NoerdDetail does; a settings page or hand-built page
  dispatches it in its `store()`), and the field writes the document. Owner class, column and type
  are locked; the type must be registered for the owner's model and the record must be of the
  current tenant
- `Support\ContentFields` is the ONE way to a field's content: `for($record, $column)` (by the
  owner columns — the truth, never the bare column), `ensure()`, `importHtml()` (HTML written
  before becomes the running text), `html($content, $language)` (sanitized running text of a
  text-only content), `forget()`

### Commands

- `php artisan noerd:install-content` — config, setup YAML, migrations (offered), the content
  languages of every tenant, "Content Languages" in the setup navigation (no tenant app)
- `php artisan noerd:update-content` — the same without migrations (picked up by `noerd:update-all`)
- `php artisan content:translate` — see "Translations"
- `php artisan content:prune-orphans [--tenant=] [--type=*] [--force]` — reports (with `--force`
  deletes) contents of a registered type whose record is gone

### Tests

- Standalone Testbench suite (`Noerd\Content\Tests\TestCase`, sqlite, ONLY this package's provider —
  no CMS, no media): `composer install && vendor/bin/pest` in the package, or from a host
  `php artisan test --compact app-modules/content/tests` (sequentially). Runtime fixture tables
  `zz_documents` (extension) / `zz_notices` (field type `content`) and the throwaway element
  `zz_shift_plan` (`Tests\Traits\CreatesContentFixtures`)
- `tests/Fixtures/ZzTranslator` stands in for the translator (bind it BEFORE the languages are
  read) — never a provider
- `ModuleBoundaryTest` asserts the boundary and that the code names no `cms_` table
