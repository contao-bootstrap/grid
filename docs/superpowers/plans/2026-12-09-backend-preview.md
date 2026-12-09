# Backend-Vorschau für verschachtelte Bootstrap-Elemente – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Grid, Akkordeon und Tabs zeigen im Contao-Backend eine statische Schema-Vorschau ihrer Kindelemente (kostenlos, in den jeweiligen Bundles); eine kostenpflichtige Erweiterung macht daraus eine interaktive Backend-Ansicht (Größe umschalten, aufklappen, Kindelement-Ansichten als Grid/Tab-Leiste/Akkordeon).

**Architecture:** `contao-bootstrap/core` definiert die Erweiterungspunkte (Größen-Resolver, Vorschau-Modus, rekursives Rendern von Kindern mit Tiefenlimit). Grid, Akkordeon und Tabs rendern ihr Schema serverseitig in ihrem Backend-Wildcard-Template und rufen für Kinder die Core-Funktion auf, die verschachtelte Container über `content_element()` rekursiv rendert. Die Erweiterung dekoriert die Core-Services (Session/Benutzereinstellung, interaktiv) und liefert JS/CSS, Leiste, Session-Route und die Layouts der Kindelement-Ansichten. Die freien Bundles funktionieren ohne die Erweiterung vollständig.

**Tech Stack:** PHP 8.2, Contao 5.3+ (getestet gegen 5.7), Symfony DI/Twig, Bootstrap 5, Vanilla-JS (Turbo-Events des Contao-Backends), PHPUnit über phpcq.

**Spec:** Design-Canvas https://claude.ai/artifact/2jHGyAvpkE3aPpvvcfE2iZ (Boards „Stufe 1“, „Stufe 2“, „Verschachtelt“, „Tabs“, „Akkordeon“, „Benutzereinstellungen“) plus die Entscheidungen in diesem Dokument.

## Machbarkeit der Trennung (Ergebnis der Prüfung)

Die Trennung ist technisch sauber möglich:

- **Kinder sind im Backend verfügbar.** `Controller::getContentElement()` lädt für Elemente mit `nestedFragments` über `FragmentCompositor::getNestedFragments()` den kompletten Baum – auch in der Backend-Vorschau. `AbstractContentElementController` übergibt `nested_fragments` unabhängig vom Scope. Die freien Bundles brauchen also keine eigenen Datenbankabfragen, und die Rekursion über `content_element(fragment)` rendert verschachtelte Container mit deren eigenem Backend-Template.
- **Rekursion bleibt im Backend-Scope.** `ContentProxy` setzt `setBackendScope()`, sobald die aktuelle Anfrage – auch die Inline-Subrequest des Eltern-Containers – im Backend läuft. `FragmentHandler` rendert Content-Elemente im Backend immer inline. Ein Kind-Container rendert dadurch sein eigenes Backend-Schema, nicht die Frontend-Ausgabe.
- **Nur veröffentlichte Kinder.** Der Compositor nutzt `findPublishedByPidAndTable()`. Die statische Vorschau zählt damit dieselben Elemente wie das Frontend; unsichtbare Elemente fehlen dort. Die Erweiterung zeigt sie in den Kindelement-Ansichten gesondert an.
- **Saubere Nahtstelle über Symfony-Decoration.** Alles, was die Erweiterung ändert, läuft über zwei Interfaces im Core (`PreviewSizeResolver`, `PreviewMode`). Die Erweiterung dekoriert sie; keine Template-Overrides in fremden Bundles nötig.
- **Interaktiv = Markup ist schon da.** Im interaktiven Modus rendern die freien Templates alle Tab-Inhalte und Akkordeon-Körper (versteckt) mit `data-bs-preview-*`-Attributen. Das Umschalten passiert ausschließlich im JS der Erweiterung. Größenwechsel lädt die Liste neu (Session → Turbo), daher rechnet die statische Vorschau immer nur eine Größe.

Grenzen und Risiken:

- Die Erweiterungspunkte liegen im LGPL-Code und sind öffentlich – geschützt ist die Erweiterung (JS, Kindelement-Ansichten, Benutzereinstellungen, Session-Route), nicht die Schnittstelle.
- Die Kindelement-Ansichten der Erweiterung hängen am Markup von `@Contao/backend/data_container/table/view/parent.html.twig` (`ul[data-controller~="contao--sortable"] > li[data-id]`). Das ist das größte Update-Risiko; Selektoren an einer Stelle bündeln.
- Contao stellt Stimulus nicht global bereit (`window.Stimulus` fehlt) → Vanilla-JS mit `turbo:load`.
- **Tabs** arbeiten heute mit `bs_tab_start`/`bs_tab_separator`/`bs_tab_end`. Teil A5 und B7 setzen die Umstellung auf verschachtelte Elemente voraus (eigener Plan, nicht Teil dieses Dokuments).

## Global Constraints

- PHP `^8.2`, `contao/core-bundle: ^5.3`; freie Bundles bleiben `LGPL-3.0-or-later`.
- Qualitätssicherung nur über `vendor/bin/phpcq run`. PHPUnit nie per `composer require` installieren; stattdessen in `companion.json` `tools.phpcq.plugins.phpunit` von `false` auf `true` setzen und Companions `project:configure` ausführen (Mensch, falls CLI fehlt).
- Companion-Dateien (`.phpcq.yaml.dist`, `.gitignore`, `.editorconfig`) nie von Hand ändern.
- Spaltenanzahl aus `tl_theme.bs_grid_columns`, Fallback `12`. Größen aus `tl_theme.bs_grid_sizes`, Standard aus `tl_theme.bs_grid_default_size`, Fallback erste Größe.
- Größen-Vererbung mobile first: nicht definierte Größe übernimmt die nächstkleinere definierte; unterhalb der ersten definierten Größe ist jede Spalte volle Breite (Bootstrap 5: `.row > *` = 100 %).
- Randfall Standardgröße: Ist die anzuzeigende Größe (Theme-Standard, Session oder Benutzereinstellung) im Grid nicht definiert, zeigt die Vorschau das Layout, das Bootstrap im Frontend anwenden würde – die nächstkleinere definierte Größe (Grid definiert xs und md, angezeigt wird lg → Layout von md, Beschriftung „lg (erbt von md)“). Gibt es keine kleinere Definition, volle Breite.
- Spaltendefinitionen wiederholen sich modulo Anzahl Definitionen, wie `Grid::getColumnByIndex()`.
- Maximale Schema-Tiefe: `3` Container-Ebenen; darunter nur Zusammenfassung „<Typ> · <n> Elemente“.
- Statische Vorschau rendert keine Inhalte der Kinder, nur Typ-Label (`CTE.<type>.0`) und Überschrift/Name.
- Interaktive Attribute: `data-bs-preview="grid|tabs|accordion"`, `data-bs-preview-pane`, `data-bs-preview-item`, `data-bs-preview-open="true|false"`.
- Session-Schlüssel der Erweiterung: `bs_preview` mit `{size: ?string, mode: 'preview'|'list'}` im Backend-Session-Bag.
- `tl_user`-Felder der Erweiterung: `bs_preview_size varchar(32) NOT NULL default ''` (leer = Theme-Standard), `bs_preview_mode varchar(8) NOT NULL default 'preview'`.

## Review Focus

1. **Mehr Kinder als Spaltendefinitionen plus unveröffentlichte Kinder** – die Vorschau muss exakt so umbrechen wie das Frontend (Modulo über die veröffentlichten Kinder). → Test in Task A2 `testRepeatsDefinitionsAndSkipsNothingButGivenChildren`.
2. **Theme ohne `bs_grid_columns` bzw. mit eigenen Größennamen (z. B. `3xl`)** – erwartet: 12 Spalten, Größen in Theme-Reihenfolge, keine festen Namen. → Task A2 `testUsesThemeSizesAndColumnFallback`.
3. **Grid-Definition fehlt oder wurde gelöscht** – Vorschau zeigt den bestehenden Fehlerhinweis statt Exception. → Task A3 `testRendersErrorWhenGridMissing`.
4. **Gewählte Größe existiert im Theme des Grids nicht** (Benutzereinstellung `xxl`, Theme kennt nur `xs–xl`) – erwartet: Theme-Standard. → Task B1 `testFallsBackToThemeDefaultForUnknownSize`.
5. **Tiefe Verschachtelung (Tab › Grid › Akkordeon › Grid)** – erwartet: ab Ebene 4 Zusammenfassung, Tiefenzähler wird auch bei Exceptions zurückgesetzt. → Task A1 `testDepthIsReleasedAfterException`.

---

# Teil A – Freie Bundles (statische Vorschau)

### Task A0: PHPUnit in den betroffenen Bundles aktivieren

**Files:**
- Modify: `companion.json` in `core`, `grid`, `accordion` (und später `tab`)

- [ ] **Step 1:** In jeder `companion.json` `tools.phpcq.plugins.phpunit` auf `true` setzen (Grid hat heute `false`).
- [ ] **Step 2:** Companion `project:configure` ausführen (oder den Menschen bitten). Erwartet: `.phpcq.yaml.dist` enthält `phpunit`, `tests/` ist als Verzeichnis eingetragen.
- [ ] **Step 3:** `vendor/bin/phpcq run` – Erwartet: grün (noch keine Tests).
- [ ] **Step 4:** Commit je Repo: `chore: enable phpunit via companion`.

### Task A1: Core – Erweiterungspunkte und rekursives Kind-Rendering

**Repo:** `contao-bootstrap/core`

**Files:**
- Create: `src/Preview/PreviewSizeResolver.php`, `src/Preview/ThemeDefaultPreviewSizeResolver.php`
- Create: `src/Preview/PreviewMode.php`, `src/Preview/StaticPreviewMode.php`
- Create: `src/Preview/SchemaDepth.php`
- Create: `src/Preview/PreviewContainerRegistry.php`
- Create: `src/View/Twig/PreviewExtension.php`, `src/View/Twig/PreviewRuntime.php`
- Create: `src/Resources/contao/templates/twig/backend/bs_preview_leaf.html.twig`, `src/Resources/public/css/preview.css`
- Modify: `src/DependencyInjection/Configuration.php` (Knoten `preview.containers`, `preview.max_depth` default `3`), Service-Konfiguration
- Test: `tests/Preview/ThemeDefaultPreviewSizeResolverTest.php`, `tests/Preview/SchemaDepthTest.php`, `tests/View/Twig/PreviewRuntimeTest.php`

**Interfaces (Produces):**

```php
namespace ContaoBootstrap\Core\Preview;

interface PreviewSizeResolver
{
    /** @param list<string> $availableSizes Theme-Größen in Reihenfolge */
    public function resolve(string $themeDefault, array $availableSizes): string;
}

interface PreviewMode
{
    public function isSchemaEnabled(): bool;   // static: true
    public function isInteractive(): bool;     // static: false
}

final class SchemaDepth
{
    public function __construct(private readonly int $maxDepth = 3) {}
    public function canEnter(): bool;
    public function enter(): void;
    public function leave(): void;
    public function current(): int;
}

final class PreviewContainerRegistry
{
    /** @param list<string> $types */
    public function __construct(private readonly array $types) {}
    public function isContainer(string $type): bool;
}
```

Twig-Funktion (in `PreviewExtension`, Runtime `PreviewRuntime`, `is_safe: ['html']`):
`bs_preview_child(ContentElementReference $fragment): string` – Container-Typ und `canEnter()` → `enter()`, `FragmentRuntime::renderContent($fragment)` in `try/finally` mit `leave()`; sonst Leaf-Template mit `type`, `label` (Übersetzung `CTE.<type>.0`), `headline` (deserialisiertes `headline.value` oder `name`), `childCount` (Anzahl `nestedFragments`-Attribut).

Die Container-Typen kommen über `prependExtensionConfig('contao_bootstrap', ['preview' => ['containers' => [...]]])` aus den Bundles.

- [ ] **Step 1: Failing tests schreiben**

```php
public function testReturnsThemeDefault(): void
{
    self::assertSame('md', (new ThemeDefaultPreviewSizeResolver())->resolve('md', ['xs', 'md', 'lg']));
}

public function testDepthStopsAtMax(): void
{
    $depth = new SchemaDepth(2);
    $depth->enter(); $depth->enter();
    self::assertFalse($depth->canEnter());
}

public function testDepthIsReleasedAfterException(): void
{
    // PreviewRuntime mit FragmentRuntime-Mock, der wirft; danach SchemaDepth::current() === 0
}

public function testRendersLeafForNonContainer(): void
{
    // Fragment Typ 'text', headline {value: 'Über mich'} → Leaf-Template erhält label + headline
}

public function testRendersSummaryWhenDepthExceeded(): void
{
    // Typ 'bs_grid_wrapper' bei voller Tiefe → Leaf mit childCount statt renderContent()
}
```

- [ ] **Step 2:** `vendor/bin/phpcq exec phpunit -- tests/Preview tests/View` – Erwartet: FAIL (Klassen fehlen).
- [ ] **Step 3:** Klassen und Service-Definitionen implementieren; `ThemeDefaultPreviewSizeResolver` als Service `ContaoBootstrap\Core\Preview\PreviewSizeResolver` aliasen, `StaticPreviewMode` als `PreviewMode` (beide öffentlich dekorierbar). Leaf-Template: eine Zeile `<span class="bs-preview-leaf">{{ label }}{% if headline %} · {{ headline }}{% endif %}{% if summary %} · {{ childCount }} Elemente{% endif %}</span>`. CSS: Klassen `bs-preview`, `bs-preview-grid`, `bs-preview-cell`, `bs-preview-offset` (schraffiert), `bs-preview-leaf`, `bs-preview-tabs`, `bs-preview-accordion`; Farben wie im Canvas (Raster `#f4f6fb`, Rahmen `#cfd3de`).
- [ ] **Step 4:** Tests grün, dann `vendor/bin/phpcq run` grün.
- [ ] **Step 5:** Commit `feat(preview): add backend preview extension points`.

### Task A2: Grid – Vorschaudaten und Platzierung

**Repo:** `contao-bootstrap/grid`

**Files:**
- Create: `src/Preview/ColumnPreview.php`, `src/Preview/PlacedCell.php`, `src/Preview/GridPreviewData.php`
- Create: `src/Preview/GridLayoutCalculator.php`, `src/Preview/GridPreviewDataFactory.php`
- Test: `tests/Preview/GridLayoutCalculatorTest.php`, `tests/Preview/GridPreviewDataFactoryTest.php`

**Interfaces (Produces):**

```php
namespace ContaoBootstrap\Grid\Preview;

final readonly class ColumnPreview
{
    public function __construct(
        public int|string $width,   // int Spalten | 'auto' | 'variable'
        public int $offset = 0,
        public int|null $order = null,
        public bool $reset = false,
        public string|null $align = null,
    ) {}
}

final readonly class PlacedCell
{
    public function __construct(
        public int $contentId, public int $start, public int $span,
        public int $row, public int $offset, public bool $repeated,
        public ColumnPreview $column,
    ) {}
}

final readonly class GridPreviewData
{
    /**
     * @param list<string> $sizes
     * @param list<string> $definedSizes
     * @param array<string, list<PlacedCell>> $layouts Schlüssel = jede Theme-Größe
     * @param array<string, string> $sourceSize     Größe → Größe, deren Definition gilt
     */
    public function __construct(
        public int $columns, public array $sizes, public string $defaultSize,
        public array $definedSizes, public array $layouts, public array $sourceSize,
    ) {}
}

final class GridLayoutCalculator
{
    /** @param list<ColumnPreview> $definitions  @param list<int> $contentIds  @return list<PlacedCell> */
    public function place(array $definitions, array $contentIds, int $columns): array;
}

final class GridPreviewDataFactory
{
    /** @param list<int> $contentIds  @throws GridNotFound */
    public function create(int $gridId, array $contentIds): GridPreviewData;
}
```

Platzierung (Algorithmus, den die Signatur nicht festlegt):
1. Definition für Kind `i` = `definitions[i % count]`, `repeated = i >= count`.
2. Ist irgendein `order` gesetzt, Kinder stabil nach `order ?? 0` sortieren.
3. Laufend `cur` (0-basiert), `row` (1): `reset && cur > 0` oder `cur + offset + span > columns` → `row++`, `cur = 0`; `start = cur + offset + 1`; danach `cur += offset + span`; `cur >= columns` → `row++`, `cur = 0`.
4. `span`: int → Wert; `'auto'`/`'equal'` → `max(1, intdiv(columns, count))`; `'variable'` → `1`; `0`/`'null'` → `columns`.

Die Factory liest `tl_bs_grid` (Felder `sizes`, `<size>Size`) und das Theme (`pid`), wandelt Definitionen mit den Regeln aus `GridBuilder::buildColumn()` in `ColumnPreview`, löst Vererbung je Theme-Größe auf und ruft den Calculator pro Größe.

- [ ] **Step 1: Failing tests schreiben**

```php
public function testRepeatsDefinitionsAndSkipsNothingButGivenChildren(): void
{
    $cells = (new GridLayoutCalculator())->place([new ColumnPreview(7), new ColumnPreview(5)], [11, 12, 13, 14], 12);
    self::assertSame([[11, 1, 7, 1, false], [12, 8, 5, 1, false], [13, 1, 7, 2, true], [14, 8, 5, 2, true]],
        array_map(static fn ($c) => [$c->contentId, $c->start, $c->span, $c->row, $c->repeated], $cells));
}

public function testOffsetAndResetBreakRows(): void
{
    // lg: [5+off1, 6, 4+off2+reset, 4] → Starts 2, 7, 3, 7; Zeilen 1, 1, 2, 2
}

public function testOrderChangesPlacement(): void
{
    // [4 order2, 4 order1, 4 order3] für ids [1,2,3] → Reihenfolge 2,1,3; Starts 1,5,9
}

public function testScalesWithColumnCount(): void
{
    // 24 Spalten, [10, 14] → Starts 1, 11, eine Zeile
}

public function testUsesThemeSizesAndColumnFallback(): void
{
    // Theme sizes ['xs','md','3xl'], columns NULL, Grid definiert nur md
    // → columns 12, sizes ['xs','md','3xl'], sourceSize ['xs'=>'xs'(volle Breite), 'md'=>'md', '3xl'=>'md']
}

public function testUndefinedDefaultSizeUsesNextSmallerDefinition(): void
{
    // Theme sizes ['xs','sm','md','lg','xl'], default 'lg'; Grid definiert xs [12,12] und md [7,5]
    // → sourceSize['lg'] === 'md', layouts['lg'] gleiche Starts/Spans wie layouts['md'] (1/7, 8/5)
}

public function testSizesBelowFirstDefinitionAreFullWidth(): void
{
    // Grid definiert nur md → layouts['xs'] alle span 12
}
```

- [ ] **Step 2:** `vendor/bin/phpcq exec phpunit -- tests/Preview` – Erwartet: FAIL.
- [ ] **Step 3:** Klassen implementieren; Factory als Service registrieren.
- [ ] **Step 4:** Tests grün, `vendor/bin/phpcq run` grün.
- [ ] **Step 5:** Commit `feat(preview): compute grid preview layout per size`.

### Task A3: Grid – statisches Schema im Backend-Wildcard

**Repo:** `contao-bootstrap/grid`

**Files:**
- Modify: `src/Component/ContentElement/GridWrapperElementController.php` (Backend-Zweig)
- Modify: `src/Resources/contao/templates/twig/backend/grid_wildcard.html.twig`
- Modify: `src/DependencyInjection/ContaoBootstrapGridExtension.php` (Prepend `preview.containers: ['bs_grid_wrapper']`)
- Test: `tests/Component/ContentElement/GridWrapperElementControllerTest.php`

**Interfaces:**
- Consumes: `PreviewMode`, `PreviewSizeResolver`, `bs_preview_child()` (A1); `GridPreviewDataFactory::create()` (A2).
- Produces: Template-Variablen `preview` (`GridPreviewData|null`), `preview_size` (string), `preview_source_size` (string, Größe deren Definition gilt), `preview_cells` (`list<PlacedCell>` der Größe), `fragments_by_id` (`array<int, ContentElementReference>`), `preview_interactive` (bool), `preview_error` (bool).

- [ ] **Step 1: Failing tests schreiben** – Controller mit Mocks für Factory, Resolver, Mode; Request im Backend-Scope.

```php
public function testPassesCellsForResolvedSize(): void { /* Resolver liefert 'lg' → preview_cells == layouts['lg'] */ }
public function testRendersErrorWhenGridMissing(): void { /* Factory wirft GridNotFound → preview_error true, keine Exception */ }
public function testShowsInheritedLayoutForUndefinedDefaultSize(): void { /* Resolver liefert 'lg', Grid definiert nur xs+md → preview_size 'lg', preview_source_size 'md', preview_cells == layouts['lg'] (= md-Layout) */ }
public function testSkipsSchemaWhenDisabled(): void { /* PreviewMode::isSchemaEnabled() false → nur bisheriger Platzhalter */ }
```

- [ ] **Step 2:** Tests laufen lassen – FAIL.
- [ ] **Step 3:** Controller: Content-IDs aus `nested_fragments` (`getContentModel()`), Größe über Resolver mit `defaultSize`/`sizes` aus den Vorschaudaten. Template: Kopfzeile (Name, Größe, „erbt von <preview_source_size>“ wenn ungleich `preview_size`, Spaltenanzahl), CSS-Grid `repeat({{ preview.columns }}, minmax(0,1fr))`, je Zelle optional Offset-Block und `bs_preview_child(fragments_by_id[cell.contentId])`; bei `preview_interactive` Attribute `data-bs-preview="grid"` und `data-bs-preview-grid="{{ data.id }}"`. Core-CSS per `{% do addCss… %}` bzw. `$GLOBALS['TL_CSS']` im Backend-Zweig einbinden.
- [ ] **Step 4:** Tests grün, `vendor/bin/phpcq run` grün.
- [ ] **Step 5: Manuell prüfen** im Contao-Backend: Artikel mit Grid aus dem Canvas-Beispiel (xs 12 / md 7-5 / lg 5+1, 6, 4+2 reset, 4). Erwartet: Schema in Theme-Standardgröße wie Board „Stufe 2“, kein JS.
- [ ] **Step 6:** Commit `feat(preview): render static grid schema in backend`.

### Task A4: Akkordeon – statisches Schema

**Repo:** `contao-bootstrap/accordion`

**Files:**
- Modify: `src/Components/ContentElement/AccordionGroupWrapperElementController.php`, `AccordionWrapperElementController.php`, `AccordionSingleElementController.php` (Backend-Zweige)
- Create: `src/Resources/contao/templates/twig/backend/accordion_schema.html.twig`
- Modify: `src/Resources/contao/templates/twig/backend/accordion_wildcard.html.twig` (nur noch für ausgeschaltetes Schema)
- Modify: Bundle-Extension (Prepend `preview.containers: ['bs_accordion_group_wrapper', 'bs_accordion_wrapper']`)
- Test: `tests/Components/ContentElement/AccordionGroupWrapperElementControllerTest.php`

**Interfaces:**
- Consumes: `PreviewMode`, `bs_preview_child()` (A1).
- Produces: Template-Variablen `items` (`list<array{id:int, headline:string, expanded:bool, single:bool, text:string, fragment:?ContentElementReference}>`), `preview_interactive`.

- [ ] **Step 1: Failing tests** – Gruppe mit drei Einträgen (einer `bs_expanded`, ein `bs_accordion_single`).

```php
public function testMarksExpandedItemsOpen(): void { /* items[0].expanded true, items[1].expanded false */ }
public function testSingleItemCarriesTextExcerpt(): void { /* single: text = strip_tags(text) gekürzt auf 160 Zeichen */ }
```

- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** Implementieren. Statisch: Köpfe aller Einträge, Körper nur bei `expanded` (Kinder über `bs_preview_child`, Single als Text). Interaktiv: alle Körper rendern, geschlossene mit `hidden`, Attribute `data-bs-preview="accordion"`, `data-bs-preview-item="{{ id }}"`, `data-bs-preview-open`. Ein alleinstehender `bs_accordion_wrapper` nutzt dasselbe Template mit einem Eintrag.
- [ ] **Step 4:** Tests + `vendor/bin/phpcq run` grün; manuell: Board „Verschachtelt“, Tab „Leistungen“ (Akkordeon mit Grid im ersten Eintrag).
- [ ] **Step 5:** Commit `feat(preview): render static accordion schema in backend`.

### Task A5: Tabs – statisches Schema (nach Umstellung auf verschachtelte Elemente)

**Voraussetzung:** Tabs-Bundle hat einen Container `bs_tab_wrapper` (oder vergleichbar) mit Tab-Einträgen als verschachtelte Container. Eigener Plan.

**Files:** analog A4 im Tabs-Bundle: Controller-Backend-Zweige, `backend/tab_schema.html.twig`, Prepend der Container-Typen, Controller-Test.

- [ ] **Step 1: Failing test** `testRendersStartTabPaneOnly`: Tab mit `active` → nur dessen Inhalt; ohne `active` → erster Tab.
- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** Tab-Leiste mit allen Titeln, „Start“ markiert; statisch nur der Start-Tab-Inhalt. Interaktiv: alle Panes, nicht aktive `hidden`, `data-bs-preview="tabs"`, `data-bs-preview-pane="{{ id }}"`.
- [ ] **Step 4:** Tests + phpcq grün; manuell Board „Verschachtelt“ (Tabs › Grid › Akkordeon).
- [ ] **Step 5:** Commit `feat(preview): render static tabs schema in backend`.

---

# Teil B – Kostenpflichtige Erweiterung „Bootstrap Backend-Ansicht“

**Repo:** neues privates Paket `contao-bootstrap/backend-view` im Ordner `/home/dmolineus/projects/vcs/contao-bootstrap/backend-view` (proprietäre Lizenz), gleicher Aufbau wie die anderen Bundles (Companion, phpcq). Benötigt `contao-bootstrap/core` mit A1 als Mindestversion (`conflict` für ältere Versionen).

### Task B1: Paket-Grundgerüst, Dekoratoren, Benutzereinstellungen

**Files:**
- Create: `composer.json`, `companion.json` (Receipt `projects/contao-bundle/5.3`, `phpunit: true`), Bundle-Klasse, Manager-Plugin
- Create: `src/Preview/SessionPreviewSizeResolver.php` (dekoriert `PreviewSizeResolver`)
- Create: `src/Preview/UserPreviewMode.php` (dekoriert `PreviewMode`)
- Create: `src/Preview/PreviewState.php` (liest/schreibt Session `bs_preview`, Fallback `tl_user`)
- Create: `contao/dca/tl_user.php` (Felder `bs_preview_size`, `bs_preview_mode`, Legende `bs_preview_legend` in Palette `login` und `admin`/`default`), `contao/languages/de|en/tl_user.php`
- Test: `tests/Preview/SessionPreviewSizeResolverTest.php`, `tests/Preview/UserPreviewModeTest.php`

**Interfaces (Produces):**

```php
final class PreviewState
{
    public function size(): string|null;        // Session → tl_user → null
    public function mode(): string;             // 'preview' | 'list'
    public function update(string|null $size, string|null $mode): void; // nur Session
}
```

Optionen für `bs_preview_size`: leerer Wert „Standardgröße des Themes“ plus die Vereinigung aller `bs_grid_sizes` aller Themes (Reihenfolge: erstes Vorkommen).

- [ ] **Step 1: Failing tests**

```php
public function testPrefersSessionOverUserSetting(): void { /* Session 'md', User 'lg' → 'md' */ }
public function testFallsBackToThemeDefaultForUnknownSize(): void { /* User 'xxl', Theme ['xs','md','lg'], Default 'md' → 'md' */ }
public function testListModeDisablesSchema(): void { /* mode 'list' → isSchemaEnabled() false */ }
public function testInteractiveWhenSchemaEnabled(): void { /* mode 'preview' → isInteractive() true */ }
```

- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** Implementieren, Dekoration per `#[AsDecorator]`.
- [ ] **Step 4:** Tests + `vendor/bin/phpcq run` grün.
- [ ] **Step 5:** Commit `feat: add preview state, decorators and user settings`.

### Task B2: Session-Route

**Files:**
- Create: `src/Controller/PreviewStateController.php`
- Test: `tests/Controller/PreviewStateControllerTest.php`

**Interfaces:** `POST /contao/bootstrap-preview/state`, Route-Defaults `_scope: backend`, `_token_check: true`; Body-Felder `size`, `mode`; Antwort `204`. Unbekannter `mode` → `400`. Größe wird nicht gegen ein Theme geprüft (das macht der Resolver).

- [ ] **Step 1: Failing tests** `testStoresSizeAndMode`, `testRejectsUnknownMode` (400).
- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** Implementieren über `PreviewState::update()`.
- [ ] **Step 4:** Tests + phpcq grün.
- [ ] **Step 5:** Commit `feat: add preview state endpoint`.

### Task B3: Leiste und Asset-Einbindung

**Files:**
- Create: `src/EventListener/PreviewAssetsListener.php` (`tl_content` `config.onload`)
- Create: `src/Preview/ToolbarConfigFactory.php`
- Create: `public/preview.js`, `public/preview.css`
- Test: `tests/Preview/ToolbarConfigFactoryTest.php`

**Interfaces:**
- Consumes: `PreviewState` (B1), `GridPreviewDataFactory` nur indirekt (Themes).
- Produces: JSON in `<script type="application/json" id="bs-preview-config">` mit `{sizes: list<string>, size: string|null, mode: 'preview'|'list', endpoint: string, token: string}`; im JS Modul-Funktionen `initToolbar(config)`, `initInteractive(root)`, `initChildView(config)`.

Der Listener ist nur aktiv, wenn die aktuelle Liste (Artikel oder Kindelement-Ansicht) mindestens einen registrierten Container enthält (`PreviewContainerRegistry`). Größenliste = Vereinigung der Theme-Größen der enthaltenen Grids; ohne Grid keine Größen-Buttons, nur Liste/Vorschau. Klick → `fetch(endpoint, {method: 'POST'})` → `Turbo.visit(location.href, {action: 'replace'})`. Initialisierung bei `turbo:load`.

- [ ] **Step 1: Failing test** `testCollectsSizesOfContainedGridThemesInOrder` (zwei Themes `['xs','md']` und `['xs','md','3xl']` → `['xs','md','3xl']`) und `testNoSizesWithoutGrid`.
- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** Implementieren; Leiste wie Board „Stufe 1“ ohne Session-Hinweis, eingefügt vor der Liste (`.tl_listing_container`).
- [ ] **Step 4:** Tests + phpcq grün; manuell: Größe umschalten in Artikel-Liste → Schema in neuer Größe nach Reload, Wert bleibt beim Seitenwechsel.
- [ ] **Step 5:** Commit `feat: add preview toolbar`.

### Task B4: Interaktivität im Schema (Artikel-Liste)

**Files:** `public/preview.js` (`initInteractive`), `public/preview.css`

- [ ] **Step 1:** In `initInteractive(root)` Klick auf Tab-Buttons in `[data-bs-preview="tabs"]` zeigt das passende `[data-bs-preview-pane]`; Klick auf Akkordeon-Köpfe toggelt `hidden` am Körper und `data-bs-preview-open`. Zustand nur im DOM, nicht gespeichert.
- [ ] **Step 2: Manuell prüfen** mit Board „Verschachtelt“ nachgebaut (Tabs › Grid › Akkordeon und Tabs › Akkordeon › Grid): Tabs schalten, Akkordeons klappen, Größenwechsel wirkt in jeder Tiefe.
- [ ] **Step 3:** `vendor/bin/phpcq run` grün.
- [ ] **Step 4:** Commit `feat: interactive tabs and accordions in schema`.

### Task B5: Kindelement-Ansicht Grid

**Files:**
- Create: `src/Preview/ChildViewConfigFactory.php`
- Modify: `src/EventListener/PreviewAssetsListener.php` (Eltern-Typ `bs_grid_wrapper` → Grid-Konfiguration anhängen)
- Modify: `public/preview.js` (`initChildView` für `type: 'grid'`)
- Test: `tests/Preview/ChildViewConfigFactoryTest.php`

**Interfaces:**
- Consumes: `GridPreviewDataFactory::create()` (A2), `PreviewState` (B1).
- Produces: JSON `{type: 'grid', columns: int, size: string, sourceSize: string, ordered: bool, cells: list<{id:int,start:int,span:int,row:int,offset:int,repeated:bool,cls:string}>, hidden: list<int>}`.

Die Factory ermittelt alle Kinder (`ContentModel::findByPidAndTable`), übergibt nur veröffentlichte IDs an `create()` und listet die übrigen in `hidden`. `cls` ist die Bootstrap-Klasse (`col-lg-5 offset-lg-1`).

- [ ] **Step 1: Failing tests** `testSeparatesUnpublishedChildren`, `testFlagsOrderedLayouts`, `testBuildsBootstrapClassNames`.
- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** Implementieren. JS: auf `ul[data-controller~="contao--sortable"]` CSS-Grid setzen, jedem `li[data-id]` `grid-column`/`grid-row`, Offsets als Hintergrund-Schraffur über `::before` im `li` (keine neuen DOM-Kinder in der sortierbaren Liste), Badge mit `cls` und „↻“ bei `repeated`, `hidden`-Einträge per `order` und volle Breite ans Ende. Bei `ordered` Ziehgriffe deaktivieren (`.drag-handle` `disabled`) und Hinweis einblenden. Modus „Liste“ → nichts tun.
- [ ] **Step 4:** Tests + phpcq grün; manuell Board „Stufe 1“ nachstellen (md Wiederholung, lg Offset/Reset, xl order, sm/xxl erben, 24 Spalten).
- [ ] **Step 5:** Commit `feat: grid layout in child view`.

### Task B6: Kindelement-Ansicht Akkordeon

**Files:** `ChildViewConfigFactory` (Typ `bs_accordion_group_wrapper`), `public/preview.js`, Test-Erweiterung

**Produces:** JSON `{type: 'accordion', items: list<{id:int, expanded:bool, single:bool}>}`.

- [ ] **Step 1: Failing test** `testAccordionConfigMarksExpandedAndSingle`.
- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** JS: Kopf jedes `li` wird zum Aufklapp-Button, `.cte_content` (enthält das freie Schema des Eintrags) per `hidden` steuern, Start offen bei `expanded`; Badge „beim Laden geöffnet“; Contaos „Alle öffnen“ bleibt unverändert nutzbar.
- [ ] **Step 4:** Tests + phpcq grün; manuell Board „Akkordeon“.
- [ ] **Step 5:** Commit `feat: accordion layout in child view`.

### Task B7: Kindelement-Ansicht Tabs (nach A5)

**Files:** `ChildViewConfigFactory` (Tabs-Container-Typ), `public/preview.js`, Test-Erweiterung

**Produces:** JSON `{type: 'tabs', panes: list<{id:int, title:string, start:bool, hidden:bool}>}`.

- [ ] **Step 1: Failing test** `testTabsConfigListsPanesWithStartAndHidden`.
- [ ] **Step 2:** FAIL bestätigen.
- [ ] **Step 3:** JS: Tab-Leiste aus `panes` vor der Liste, nur das `li` des gewählten Tabs sichtbar, Start-Tab markiert, unsichtbare gestrichelt. Sortieren bleibt im Modus „Liste“ (Ziehen in der Leiste ist bewusst nicht Teil dieses Plans).
- [ ] **Step 4:** Tests + phpcq grün; manuell Board „Tabs“.
- [ ] **Step 5:** Commit `feat: tab layout in child view`.

---

## Reihenfolge und Releases

1. A0 → A1 (core release) → A2, A3 (grid release) → A4 (accordion release).
2. B1–B6 gegen diese Releases; erste Version der Erweiterung.
3. Tabs-Umstellung (eigener Plan) → A5 (tab release) → B7.
