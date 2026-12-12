# Phase 28: CDKR and the Contextual Lens in the Workspace

Plan of 11 December 2026, for Dr Johan Pieterse's approval. The framework is published at https://openric.org/cdkr/ (Documents 00, 01, 02 and 04, and the conceptual paper); this plan is the Workspace part of it (Document 03), rewritten against the code as it stands at v0.0.183.

## What we are building, in one paragraph

A researcher or archivist defines a **lens**: the units, agents, places or activities to start from, the relation types to follow and in which direction, how far, and which assertions count (documented only, or inferred too; accepted, disputed). The Workspace runs it under the reader's own read rights, keeps what it found as a **result** with its own identifier, and shows that one result as a graph, an accessible table, a timeline, a map or a printed inventory without selecting again. A lens can be saved, revised, shared (sharing grants nothing) and run again; a result can be frozen and cited. Nothing a lens does writes to the archival description.

## Rules this phase keeps

- No new archival entity, no copy of a description, no second permission store. Every node and edge a lens reaches passes `EntityKinds::readable` (records) or the matching check of its kind, as the finding aid now does (28a).
- Vocabularies, never enums: lens purposes, assertion kinds, review statuses and representation kinds are SKOS rows, each with its `openricx:` term; a missing term goes to openric/spec as an issue first.
- The existing contracts do not change: `/api/ric/v1/graph` stays single-root, depth 1 to 3 (Graph Traversal 0.7.1); `GraphProfilesTest` runs unchanged in every sub-phase.
- Model-made relations keep their Inferred-Provenance markers (`openricx:assertionStatus`, `confidence`, `inferenceReceipt`, `humanConfirmed`) through a lens, into its result and its exports.
- The published triple store (Fuseki 6.3.0) holds only what is published. A public lens may read it; a staff lens runs on the database.
- Each sub-phase is one release, built end to end with its tests, help guide, decisions page row and openric.org text, then released by Dr Johan Pieterse with `bin/release VERSION KIND`. `pint --test` before every commit; no tests while a deploy runs.

## The sub-phases

### 28a - security first (defect; done in v0.0.184)

The finding aid, inventory and every export built on `RecordService::hierarchy()` (EAD, METS, preservation packages, Archivematica transfers) checked units inside the top one only for the read permission, so a unit under a full embargo, a classification or a community protocol showed to staff who may not read it, as long as the unit above it was open. `hierarchy()` now applies the whole read check. Tests in `EmbargoTest`, `SecurityClearanceTest` and `CommunityProtocolTest` failed before the fix and pass after it. The same check now stands where only the read permission was asked: a record's own export, the hierarchy, the units inside a record, recent records, box lists, the SWORD service document, access requests, instantiations, provenance and packages. The finding aid's drafts follow the exports' rule: only when the account may see the drafts of every unit in it.

### 28b - the decision and the grammar

- ADR 0026 *Contextual lenses*: lens, execution, result, representation and provenance as application objects, not RiC classes; what is stored and what is computed; why not Sparnatural's saved queries alone (they do not carry the access rules, the assertion policy or a result identity).
- `resources/schemas/lens-definition.schema.json` (JSON Schema 2020-12), the minimum exchange subset of Document 02 section 3: seeds, predicates, direction, depth 0 to 3, entity types, assertion kinds, review statuses, catalogues, limits. Unknown fields and unknown predicates are refused, never ignored.
- `app/Discovery/Lens/LensDefinition.php`: validates a definition against the schema and against the institution's relation types (the predicates must be RiC-O 1.1 relation IRIs the Workspace knows; RiC-O 1.2 terms behind a capability flag once released).
- The vocabularies: `lens-purpose`, `assertion-kind` (documented, inferred, unknown), `review-status` (accepted, disputed, unreviewed, rejected), `representation-kind`.
- Tests: the four negative fixtures of Document 02 (depth, empty predicates, bad seed IRI, an arbitrary query field) plus an unknown predicate.

### 28c - running a lens

- `app/Discovery/Lens/Traversal.php`, taken out of `app/Discovery/Graph.php`: breadth first from several seeds, a predicate allowlist and direction, each node expanded once at its least depth, cycles ending, stable order (seed, predicate, endpoint, assertion id). The read check runs before a node or edge is admitted, so a node the reader may not see is never walked through and is not counted. Authorised nodes walked through but not selected are kept as *context*, marked so.
- Ceilings: 100 seeds, 100 predicates, 1,000 nodes, 5,000 edges, 30 seconds, lowered by the institution's settings; past a ceiling the result is labelled partial, never cut silently. No count of what was withheld is shown or logged.
- `Graph.php` keeps its 40-node picture and its contract, calling the traversal with one seed.
- Tests: Document 02 A02, A03, A04, A07 and A13 against a synthetic fixture with two institutions, a cycle, a restricted middle node and a restricted edge between two open ones.

### 28d - keeping lenses and results

- Tables (additive migrations, UUIDs, institution-scoped): `lens_definitions` (owner, title, purpose concept, current revision, sharing), `lens_revisions` (the definition JSON, immutable, numbered; a stale edit is refused), `lens_executions` (status queued/running/succeeded/partial/failed/cancelled, effective limits, who ran it, the audit chain position as the source revision), `lens_results` (the manifest: selected IRIs, context IRIs, assertion ids, completeness, replay level, SHA-256 over RFC 8785 canonical JSON).
- Reuse: ownership, scheduling and alerts from `app/Research/SavedSearches.php`; share tokens from `app/Research/Collections.php` (opening on their own host only, as v0.0.179 made them); long runs on the existing queue, the read check made again before a result is released.
- Tests: A09, A10, A17, and a shared lens run by a reader with fewer rights returning fewer nodes and no sign of the rest (A05).

### 28e - the lens in the interface

- Discover > Lenses on the staff side and, for public lenses, the public catalogue: three presets that show their rules (an institution's governance, a person's relations, an arrangement), then the full form. Every field shows its `openricx:` term under Show RiC terms.
- One result, several views: the existing graph (`resources/views/discover/graph.blade.php`) and an accessible table, switched without running the lens again; context nodes drawn and listed apart from selected ones; a partial result says so at the top.
- An evidence panel per edge: the relation's source and description (v0.0.160), its assertion kind and review status, and the Inferred-Provenance markers for a model-made one.
- The name-first explorer (phase 27) offers "Make a lens from here" with the chosen name as its seed.
- Tests: A08, A18 in `AccessibilityTest` and the axe and keyboard checks in `tests/browser/` (WCAG 2.2 AA), extended to the lens pages.

### 28f - historical finding aids as evidence

- On EAD import (`app/Exchange/Import/ImportService.php`) the source inventory can be kept as a unit of its own with its file as an instantiation, documentary form *finding aid* (a concept row, not a new class), its EAD header identity and checksum; the units made from it point to it as their source.
- A second import of the same inventory adds its evidence to relations already there instead of skipping them (`ImportService::relate`), and a second, different inventory's competing value is kept beside the first with its own source (A06, A12).
- A lens result can be printed as an inventory; a printed one that is issued and kept is registered as a record by the existing workflow, never on render.

### 28g - time and place

- Date roles (creation, existence, validity of an assertion), overlap or containment, precision, and what to do with undated units, as Document 02 section 3.1 sets out; place by relation role and coordinate source.
- Timeline (`resources/views/discover/timeline.blade.php`) and map views of a result, each listing what it could not place (A15).

### 28h - freezing, citing and publishing

- Freeze a result: its manifest becomes a citable edition with its own identifier and a citation through `app/Research/Citations.php`; a frozen result is still read under today's rights (A11), and a withdrawn one answers with a tombstone where policy allows (A19).
- A result into a replication pack (`app/Research/ReplicationPack.php`, RO-Crate 1.1) with its manifest and replay level.
- The lens definition and result in the RiC-O and JSON-LD exports as application objects in the `openricx:` namespace, after the terms are agreed in openric/spec.

### 28i - exchange and evaluation

- Import and export a lens definition as JSON; a lens from elsewhere is validated like a new one and carries no rights.
- The synthetic corpus S1 of Document 04 as `php artisan workspace:cdkr-fixture`, two catalogues, and the S3 load run on the capacity database with `bin/capacity`.
- The comparative study of Document 04 (finding aid, explorer, Sparnatural, lens) is research work outside the release, run when ethics approval and participants exist.

### Later, with phase 17

Federated lenses across union catalogue peers (`app/Federation/FederatedSearch.php`, `Trust.php`), lenses that propose inferred relations, and AI narratives over a result: all through the review queue, none written back.

## Order and size

| Sub-phase | Depends on | Rough size |
| --- | --- | --- |
| 28a | none | done |
| 28b | none | small |
| 28c | 28b | medium |
| 28d | 28c | medium |
| 28e | 28d | large |
| 28f | 28b | medium, can run beside 28c to 28e |
| 28g | 28e | medium |
| 28h | 28d, 28e | medium |
| 28i | 28h | small, plus the study |

: Phase 28 sub-phases

The pilot is ready after 28e (lenses that can be defined, run, kept and seen safely). 28f to 28i follow as evidence of need appears.

## Decisions for Dr Johan Pieterse

1. **The feature freeze.** The freeze was waived for the openric.org pages only. 28b onwards are features: build them on a branch and hold them until the freeze lifts, or waive it for phase 28.
2. **Public lenses in the first release, or staff only?** Staff only is smaller and safer; public lenses need the published-store path as well.
3. **Where the lens terms live.** Proposed: `openricx:Lens`, `openricx:LensExecution`, `openricx:LensResult` in the OpenRiC namespace, raised in openric/spec before 28h.
