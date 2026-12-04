# Security tester's pack

For an independent security tester asked to break the OpenRiC Workspace before it holds an institution's records. Prepared on 4 December 2026 for roadmap R1, after the external audits of 7 and 8 November 2026 and the adversarial tests that followed them. It tells you what is in scope, how to set up, what our own tests already try (so your time goes on what they do not), and how to report.

## Scope

**In scope:** the Workspace application from https://github.com/openric/workspace, at the commit or tag you are given, installed by you on infrastructure you control. That includes the staff side, the public catalogue (`/discover`), the API (`/api/ric/v1`), OAI-PMH, IIIF (`/iiif`), the SPARQL endpoint if you install Fuseki, every token link, file upload and delivery, imports, background jobs, the install scripts (`bin/install`, `docker/`) and the deploy script (`deploy/deploy.sh`).

**Out of scope:** workspace.openric.org and every other host we run, the OpenRiC reference service, viewer and capture client (they have their own policy in openric/spec `SECURITY.md`), the AI gateway the Workspace can call, GitHub itself, and social engineering of anyone.

**Not to be done anywhere:** denial of service against a host you do not own, and anything that touches real records. The Workspace you test holds synthetic data only.

## Rules of engagement

Test your own install. You may do anything to it, including reading the database and the code; this is a white-box review and we would rather you found a problem by reading than missed it by not. If you believe a problem also affects workspace.openric.org, show it on your own install and tell us; do not try it there.

Stop and report at once, by the private channel below, anything that would let an outsider read unpublished or embargoed material, act as another account, reach another institution's data, run code on the server, or make the server ask an address inside its network. We acknowledge within five working days and agree a disclosure date with you; once fixed we publish an advisory crediting you unless you ask us not to.

## Setting up

1. Install from the tag you were given, by `INSTALL.md` or `docker/README.md`, with every experimental module on (`WORKSPACE_MODULES=all`) so the whole surface is there. Then repeat your key checks with none on (`WORKSPACE_MODULES=`), since a module switched off must answer 404 at every one of its addresses.
2. Load the demonstration dataset (`php artisan workspace:demo`): about 40 synthetic records, published and unpublished, one closed, with an editor (`archivist@demo.invalid`) and a reader (`reader@demo.invalid`).
3. Add a second institution on a second host name, so that what must stay apart can be tried:

        sudo -u www-data SECOND_HOST=hills.test SECOND_EMAIL=tester@hills.test php artisan tinker governance/packs/second-institution.php

   Point `hills.test` at the same server (a hosts entry and a second nginx `server_name`). Each institution is served on its own host; the host decides which institution a public page, a token link or an IIIF address belongs to.
4. Give yourself, in each institution, an administrator, an editor and a reader, and keep a visitor's browser with no account. Publish some records in the second institution and embargo one in each.
5. Start a listener you can watch on a port of the server's own loopback (for example `python3 -m http.server 18766 --bind 127.0.0.1`), and another on a private address of your network, to see if anything you feed the Workspace makes it call out.

`SECURITY.md` lists what the Workspace claims about itself. Each claim is a test.

## What our own tests already try

These run in CI on every release and refuse the release when they fail. They are where we looked; findings outside them are the most valuable. The test files are in `tests/Feature/`.

| Area | What is tried | Tests |
|---|---|---|
| Public access | Draft, embargoed, deleted and classified records through every public surface: pages, search, API, GraphQL, OAI-PMH, IIIF, sitemaps, ResourceSync, feeds, exports | `PublicAccessMatrixTest`, `AccessMatrixTest`, `PublicCatalogueSqlTest` |
| Staff permissions | Every role against every action on every kind of entity | `AccessMatrixTest`, `RolesAndPermissionsTest` |
| Token links | Each kind (share link, report, bibliography, favourites, repatriation claim, offline catalogue) opened on another institution's host; another record's file through a link; revoked, expired, used-up links; the issuer losing their reading | `AdversarialLinksTest` |
| IIIF | An access token of one institution asking for another's file; no token, a made-up one, a disabled account's; thumbnails and reference copies of drafts and embargoed records; manifests naming hidden files | `AdversarialLinksTest`, `IiifServicesTest` |
| Caches | Files and signed-in pages kept by no shared cache; a public explorer built while staff were signed in | `AdversarialLinksTest` |
| Background jobs | Another institution's jobs listed, opened, cancelled or exported; a job made for another institution's object | `AdversarialLinksTest` |
| Archives | Tar and zip with symbolic and hard links, climbing and absolute names, too many entries, too many bytes; 7z where installed | `AdversarialFilesTest` |
| Crafted files | SVG and HTML passed off as images; ImageMagick handed URLs, MSL, MVG, text and list files; malformed PDF and Office files; LibreOffice converting a document that links to an address; XML entities (external, parameter, billion laughs) in EAD, METS and file plans | `AdversarialFilesTest` |
| Outbound requests | Inside addresses in every spelling (decimal, octal, IPv6, IPv4-mapped, 100.64/10, metadata); redirects to inside addresses; a DSpace peer's REST address; sign-in provider endpoints; SPARQL `SERVICE` | `AdversarialOutboundTest` |
| Modules | Every route has a name; every experimental route answers 404 with its module off; no controller mixes modules unreviewed | `ModulesTest` |
| Sign-in | Failed sign-ins throttled and audited without the password; password rules; set-password links used once; single sign-on | `AccessAndAuditTest`, `AccountManagementTest`, `SignOnTest` |
| Audit log | The chain verifies; a row changed or removed around the application is found; the database refuses an unchained row | `AuditChainTest` |
| Deploy | A release whose CI jobs did not all pass; a tag not signed by a key the live release allows | `ReleaseControlTest` |

`grep -l` over `tests/Feature` finds the tests of any other area.

## Where we would look next

Nothing below is known to be broken. It is where our own tests are thinnest:

- **Access by identifier.** Every staff address takes a UUID. Try each with an object of the other institution and an object your role may not touch: records, agents, instantiations, files, accessions, loans, research objects, reports. We test many but not all of more than 1,200 routes.
- **The graph.** The public relationship graph, the record set explorer and the graph API: can a hidden entity's label or a relation to it be read from what is drawn, counted or offered as a choice?
- **Search and suggestions.** Autocomplete, facets, counts and "did you mean" can leak what a list hides.
- **Imports.** EAD, EAC-CPF, CSV, Excel, RiC-O, BagIt and Archivematica DIPs, by dry run and for real: formula injection in exports made from imported values, oversized fields, malformed encodings, names that are paths.
- **Files.** Polyglots (a file that is two formats), files that change type between scan and conversion, very large images (decompression bombs), video and 3D models.
- **The API.** Keys and their scopes, keys of a disabled account, proposals written through the API reaching the record without review, GraphQL depth and cost.
- **Concurrency.** Two people editing, publishing or embargoing the same record at once; a link revoked while it is being used; a job cancelled as it starts.
- **The install.** File permissions after `bin/install` and after an update; secrets in logs, shell history, process lists or backups; the Docker image's users and ports.

## Reporting

**Privately**, for anything that could harm an install: the Security tab of the repository ("Report a vulnerability"), or email to the address in `SECURITY.md` with "OpenRiC Workspace security" in the subject.

**Publicly**, for hardening suggestions with no exploit: an issue on the repository.

For each finding give: the commit tested; the steps to repeat it from a fresh install with the demonstration dataset and the second institution; what an attacker gains; and your rating on this scale.

| Rating | Meaning | Examples |
|---|---|---|
| Critical | An outsider reads or changes what they should not, or runs code, with no account | Unpublished record through a public address; code run through an upload |
| High | The same with an ordinary account, or across institutions | One institution's editor reading another's files; a reader publishing |
| Medium | A real weakening that needs another fault, or leaks something minor | A hidden entity's label in a graph; the server calling an inside address with no answer read |
| Low | Hardening; defence in depth | A missing header; a verbose error |

CVSS 4.0 vectors are welcome beside the rating. Tell us also what you tried that held: a list of attacks that failed is evidence for the institutions that will rely on the Workspace, and we publish it with the report if you agree.

## When you are done

A dated report signed by you: scope and commit, setup, method, findings by rating with their steps, what held, and what you did not have time for. We answer each finding, fix and retest, and record the outcome in `ROADMAP.md` and on https://openric.org/application/decisions/.
