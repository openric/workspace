<?php

// OpenRiC Workspace - application settings.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

return [

    // The OpenRiC specification release this build implements (ADR 0003, rule 1;
    // conformance/README.md). Raised only together with the conformance matrix.
    'openric_spec_version' => '0.61.13',

    // Ed25519 key that signs every audit row (ADR 0004). Kept outside git and the
    // database, readable only by the application; back it up with the database.
    'audit_signing_key' => env('WORKSPACE_AUDIT_SIGNING_KEY', storage_path('keys/audit-signing.sk')),

    // The Workspace's own vocabularies, bundled with the code (resources/vocabularies).
    'bundled_vocabularies' => ['account-role.ttl', 'permission.ttl', 'audit-action.ttl', 'description-element.ttl', 'language-value-state.ttl', 'description-status.ttl', 'description-detail.ttl', 'level-of-description.ttl', 'record-kind.ttl', 'date-property.ttl', 'date-qualifier.ttl', 'name-type.ttl', 'identifier-type.ttl', 'relation-type.ttl', 'relation-state.ttl', 'relation-certainty.ttl', 'assertion-origin.ttl', 'assertion-status.ttl', 'concept-scheme-kind.ttl', 'concept-match-type.ttl', 'agent-type.ttl', 'carrier-type.ttl', 'file-use.ttl', 'file-availability.ttl', 'container-type.ttl', 'storage-place-type.ttl', 'container-status.ttl', 'capacity-unit.ttl', 'storage-security-level.ttl', 'api-scope.ttl', 'proposal-kind.ttl', 'rights-basis.ttl', 'rights-statement.ttl', 'licence.ttl', 'copyright-status.ttl', 'rights-act.ttl', 'rights-restriction.ttl', 'tk-label.ttl', 'label-applier.ttl', 'job-type.ttl', 'job-status.ttl', 'watermark-type.ttl', 'watermark-position.ttl', 'email-bounce-type.ttl', 'email-status.ttl', 'access-request-status.ttl', 'access-request-urgency.ttl', 'usage-event.ttl', 'web-crawler.ttl', 'report-status.ttl', 'report-section-type.ttl', 'report-frequency.ttl', 'repository-type.ttl', 'access-request-type.ttl', 'access-type.ttl', 'access-request-scope.ttl', 'icip-sensitivity.ttl', 'community-access-condition.ttl', 'display-standard.ttl', 'display-element.ttl', 'rad-material-designation.ttl', 'dcmi-type.ttl', 'mods-resource-type.ttl', 'acquisition-type.ttl', 'accession-resource-type.ttl', 'processing-status.ttl', 'processing-priority.ttl', 'accession-event-type.ttl', 'deaccession-scope.ttl', 'caais-extent-type.ttl', 'caais-extent-unit.ttl', 'caais-content-type.ttl', 'caais-carrier-type.ttl', 'caais-preservation-type.ttl', 'caais-source-confidentiality.ttl', 'agreement-type.ttl', 'agreement-status.ttl', 'agreement-right.ttl', 'agreement-permission.ttl', 'agreement-restriction-type.ttl', 'popia-category.ttl', 'agreement-document-type.ttl', 'reminder-type.ttl', 'reminder-recurrence.ttl', 'reminder-priority.ttl', 'reminder-status.ttl', 'intake-status.ttl', 'intake-priority.ttl', 'timeline-event.ttl', 'attachment-category.ttl', 'appraisal-type.ttl', 'appraisal-significance.ttl', 'appraisal-recommendation.ttl', 'valuation-type.ttl', 'valuation-method.ttl', 'appraisal-sector.ttl', 'container-condition.ttl', 'rights-access.ttl', 'provenance-current-status.ttl', 'provenance-custody-type.ttl', 'provenance-acquisition-type.ttl', 'provenance-certainty.ttl', 'provenance-research-status.ttl', 'cultural-property-status.ttl', 'provenance-owner-type.ttl', 'provenance-evidence-type.ttl', 'provenance-document-type.ttl', 'provenance-transfer-type.ttl', 'workflow-scope.ttl', 'workflow-trigger.ttl', 'workflow-step-type.ttl', 'workflow-action.ttl', 'workflow-task-status.ttl', 'workflow-priority.ttl', 'workflow-decision.ttl', 'workflow-history-action.ttl', 'workflow-escalation-action.ttl', 'publish-gate-rule-type.ttl', 'publish-gate-severity.ttl', 'iiif-behavior.ttl', 'iiif-resource-type.ttl', 'iiif-validation-check.ttl', 'iiif-validation-status.ttl', 'embargo-type.ttl', 'embargo-reason.ttl', 'retention-schedule-status.ttl', 'retention-trigger.ttl', 'disposal-action-type.ttl', 'disposal-status.ttl', 'review-decision.ttl', 'privacy-request-type.ttl', 'privacy-request-status.ttl', 'lawful-basis.ttl', 'processing-register-status.ttl', 'breach-type.ttl', 'breach-severity.ttl', 'breach-status.ttl', 'notification-recipient.ttl', 'notification-method.ttl', 'complaint-type.ttl', 'paia-section.ttl', 'paia-access-form.ttl', 'paia-refusal-ground.ttl', 'dpia-status.ttl', 'privacy-request-priority.ttl', 'report-category.ttl', 'pii-scan-status.ttl', 'pii-scan-coverage.ttl', 'redaction-type.ttl', 'redaction-pattern.ttl', 'favourite-visibility.ttl', 'order-status.ttl', 'payment-status.ttl', 'feedback-type.ttl', 'feedback-status.ttl', 'share-link-event.ttl', 'researcher-affiliation.ttl', 'identity-document-type.ttl', 'researcher-status.ttl', 'verification-type.ttl', 'verification-status.ttl', 'seat-type.ttl', 'booking-status.ttl', 'seat-assignment-status.ttl', 'material-request-type.ttl', 'request-priority.ttl', 'material-location.ttl', 'material-request-status.ttl', 'request-queue-type.ttl', 'equipment-type.ttl', 'equipment-condition.ttl', 'equipment-booking-status.ttl', 'return-condition.ttl', 'custody-handoff-type.ttl', 'reproduction-status.ttl', 'reproduction-type.ttl', 'colour-mode.ttl', 'reproduction-item-status.ttl', 'delivery-method.ttl', 'bibliography-entry-type.ttl', 'citation-style.ttl', 'alert-frequency.ttl',
        'annotation-type.ttl', 'annotation-visibility.ttl', 'selector-type.ttl', 'notebook-item-type.ttl', 'diary-entry-type.ttl', 'research-workspace-visibility.ttl',
        'workspace-member-role.ttl', 'membership-status.ttl', 'workspace-resource-type.ttl',
        'submission-status.ttl', 'submission-item-type.ttl', 'submission-source.ttl', 'submission-review-action.ttl',
        'research-project-type.ttl', 'research-project-status.ttl', 'research-project-visibility.ttl', 'project-role.ttl', 'project-resource-type.ttl', 'link-type.ttl', 'milestone-type.ttl', 'milestone-status.ttl', 'team-role.ttl', 'team-status.ttl', 'output-type.ttl', 'output-identifier-type.ttl', 'output-status.ttl', 'project-activity-type.ttl', 'project-export-format.ttl',
        'claim-type.ttl', 'claim-status.ttl', 'claim-evidence-type.ttl', 'confidence-level.ttl', 'claim-provenance.ttl', 'claim-source-type.ttl', 'evidence-relationship.ttl', 'hypothesis-status.ttl', 'hypothesis-evidence-relationship.ttl', 'contradiction-kind.ttl', 'contradiction-severity.ttl', 'finding-status.ttl', 'contradiction-source.ttl', 'decision-type.ttl', 'memory-kind.ttl', 'memory-status.ttl', 'analysis-result-type.ttl', 'analysis-relationship.ttl', 'analysis-code-kind.ttl',
        'snapshot-status.ttl', 'timeline-date-type.ttl', 'source-kind.ttl', 'source-form.ttl', 'source-completeness.ttl', 'resolution-status.ttl', 'field-alert-type.ttl', 'report-template-type.ttl', 'research-report-status.ttl', 'research-report-section-type.ttl', 'peer-review-status.ttl',
        'writing-doc-type.ttl', 'writing-status.ttl', 'publication-status.ttl', 'protocol-status.ttl', 'brief-status.ttl', 'argument-slot.ttl', 'triage-category.ttl', 'read-status.ttl', 'journal-kind.ttl', 'journal-status.ttl', 'issue-status.ttl', 'article-status.ttl', 'target-journal-status.ttl',
        'funder-type.ttl', 'funding-status.ttl', 'currency.ttl', 'grant-template.ttl', 'grant-draft-status.ttl', 'grant-call-status.ttl', 'dmp-template.ttl', 'dmp-status.ttl', 'ethics-approval-type.ttl', 'ethics-status.ttl', 'consent-basis.ttl', 'data-sensitivity.ttl', 'doi-state.ttl', 'impact-signal-type.ttl',
        'lecture-type.ttl', 'lecture-status.ttl', 'lecture-media-type.ttl', 'lecture-resource-type.ttl', 'course-status.ttl', 'enrolment-status.ttl', 'quota-scope.ttl', 'quota-period.ttl', 'notification-type.ttl', 'digest-frequency.ttl', 'odrl-policy-type.ttl', 'odrl-action.ttl', 'document-type.ttl', 'print-template-type.ttl', 'inbox-kind.ttl', 'inbox-origin.ttl', 'inbox-status.ttl',
        'file-plan-node-type.ttl', 'file-plan-status.ttl', 'file-plan-import-source.ttl', 'file-plan-import-status.ttl', 'email-capture-source.ttl', 'email-capture-status.ttl', 'classification-rule-type.ttl', 'classification-apply-on.ttl', 'declaration-status.ttl', 'compliance-framework.ttl', 'assessment-status.ttl',
        'clearance-action.ttl', 'clearance-request-type.ttl', 'clearance-request-status.ttl', 'clearance-request-priority.ttl',
        'narssa-transfer-status.ttl', 'export-permit-status.ttl',
        'naz-closure-type.ttl', 'naz-protection-type.ttl', 'naz-permit-type.ttl', 'naz-permit-status.ttl', 'naz-schedule-status.ttl', 'naz-records-class.ttl', 'naz-access-restriction.ttl', 'naz-transfer-type.ttl', 'naz-transfer-status.ttl', 'cdpa-licence-tier.ttl', 'licence-status.ttl', 'jurisdiction-pack.ttl', 'label-page-size.ttl', 'label-barcode-source.ttl', 'label-qr-target.ttl', 'intake-outcome.ttl', 'duplicate-rule-type.ttl', 'duplicate-status.ttl', 'custom-field-type.ttl',
        'vendor-type.ttl', 'vendor-status.ttl', 'vendor-service-type.ttl', 'vendor-transaction-status.ttl', 'vendor-payment-status.ttl', 'condition-grade.ttl', 'vendor-attachment-type.ttl',
        'fixity-frequency.ttl', 'fixity-scope.ttl', 'fixity-run-status.ttl', 'fixity-trigger.ttl', 'fixity-outcome.ttl', 'fixity-failure-status.ttl', 'sign-in-match.ttl', 'two-factor-policy.ttl', 'rule-status.ttl', 'premis-event-type.ttl', 'premis-event-outcome.ttl', 'premis-agent-type.ttl', 'format-risk.ttl', 'format-action.ttl', 'normalisation-purpose.ttl', 'conversion-tool.ttl', 'conversion-status.ttl', 'migration-plan-status.ttl', 'migration-quality-impact.ttl', 'replication-target-type.ttl', 'replication-operation.ttl', 'replication-status.ttl', 'oais-package-type.ttl', 'package-status.ttl', 'package-format.ttl', 'package-object-role.ttl', 'archivematica-job-status.ttl', 'archivematica-direction.ttl', 'archivematica-link-status.ttl', 'federation-peer-type.ttl', 'federation-search-status.ttl', 'federation-verification.ttl', 'harvest-status.ttl', 'harvest-action.ttl', 'federation-trust-level.ttl', 'federation-discovery-status.ttl', 'vocabulary-sync-direction.ttl', 'vocabulary-conflict-rule.ttl', 'vocabulary-change-type.ttl', 'join-request-status.ttl', 'loan-status.ttl', 'site-article-status.ttl', 'article-attachment-kind.ttl', 'article-comment-status.ttl', 'landing-block-type.ttl', 'doi-action.ttl', 'doi-queue-status.ttl', 'datacite-resource-type.ttl', 'funder-identifier-type.ttl', 'datacite-event-relation.ttl', 'datacite-event-status.ttl', 'publish-gate-outcome.ttl', 'print-page-size.ttl', 'page-orientation.ttl', 'display-action.ttl', 'thumbnail-size.ttl', 'browse-view.ttl', 'browse-sort.ttl', 'sort-direction.ttl', 'ai-service.ttl', 'mention-state.ttl', 'authority-decision.ttl', 'lookup-source.ttl', 'role-language-kind.ttl', 'repatriation-claim-status.ttl', 'repatriation-party.ttl', 'repatriation-message-visibility.ttl', 'repatriation-knowledge-type.ttl', 'repatriation-knowledge-status.ttl', 'endangered-risk.ttl', 'endangered-urgency.ttl', 'capture-status.ttl', 'inbound-flag-status.ttl', 'community-contribution-status.ttl', 'language-contribution-type.ttl', 'research-lead-status.ttl', 'record-documentary-form.ttl', 'webhook-event.ttl', 'webhook-delivery-status.ttl', 'offline-catalogue-mode.ttl', 'hotspot-type.ttl', 'ar-placement.ttl', 'ai-risk-class.ttl', 'ai-lifecycle.ttl', 'ai-role.ttl', 'risk-level.ttl', 'ai-risk-status.ttl', 'ai-risk-use.ttl', 'chat-role.ttl', 'chat-review.ttl'],

    // API keys (ADR 0007, Heratio's ApiKeyService): what an account must hold, anywhere, for a key it
    // owns to carry each scope (api-scope vocabulary), as [action, kind] pairs of which any one will do.
    // read needs nothing: an API read sees what the Public role sees. A key loses a scope at once when
    // its account no longer qualifies.
    'api_scope_requires' => [
        'read' => [],
        'write' => [['create', 'description'], ['update', 'description'], ['create', 'authority'], ['update', 'authority']],
    ],

    // Staff notices on WhatsApp, after CallHub: the Workspace holds no WhatsApp credential. It writes each message into
    // the estate's spool and ahg-whatsapp-watcher (root, holding the token) sends it. Off until switched on. Meta lets a
    // business open a conversation only with an approved template, so every notice is the one template, its parameters
    // in the order Meta approved: the institution, the mail's subject, the link.
    'whatsapp' => [
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
        'spool' => env('WHATSAPP_SPOOL', '/var/spool/ahg-whatsapp'),
        // The number messages are sent from, in E.164 digits: never sent to, as a message to it reaches nobody.
        'sender' => env('WHATSAPP_SENDER', '27648830533'),
        'country_code' => env('WHATSAPP_COUNTRY_CODE', '27'),
        'template' => env('WHATSAPP_TEMPLATE', 'ahg_system_notice'),
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
    ],

    // Requests a key may make per hour unless it says otherwise (Heratio's default rate limit).
    'api_key_hourly_limit' => (int) env('WORKSPACE_API_KEY_HOURLY_LIMIT', 1000),

    // The shape of the permission matrix: for each kind of record (record-kind
    // vocabulary), the actions that apply to it (permission vocabulary), as
    // Heratio has one action list per class (ADR 0005).
    'permission_matrix' => [
        'institution' => ['manage-institution', 'manage-accounts', 'manage-roles', 'view-audit-log', 'manage-workflows', 'manage-privacy', 'manage-shop', 'manage-reading-room', 'review-submissions', 'manage-repatriation', 'make-offline-catalogues'],
        'repository' => ['read', 'create', 'update', 'delete', 'publish'],
        'description' => ['read', 'create', 'update', 'delete', 'view-draft', 'publish', 'read-master', 'read-reference', 'read-thumbnail', 'translate', 'review-proposals', 'review-access-requests'],
        'vocabulary' => ['create', 'update', 'delete', 'publish'],
        'authority' => ['read', 'create', 'update', 'delete', 'publish'],
        'storage' => ['read', 'create', 'update', 'delete'],
        'accession' => ['read', 'create', 'update', 'delete'],
        'agreement' => ['read', 'create', 'update', 'delete'],
        'vendor' => ['read', 'create', 'update', 'delete'],
    ],

    // Which date properties (date-property vocabulary) each kind of entity (App\Relations\EntityKinds,
    // and names and relations) offers on screen, in this order (ADR 0006). The store accepts any of them.
    'date_properties' => [
        'record' => ['creation', 'accumulation', 'associated'],
        'agent' => ['existence', 'associated'],
        'agent:person' => ['existence', 'birth', 'death', 'associated'],
        'repository' => ['existence', 'associated'],
        'name' => ['used-from', 'used-to'],
        'relation' => ['beginning', 'end', 'relation'],
        'place' => ['existence', 'associated'],
        'activity' => ['associated', 'beginning', 'end'],
        'rule' => ['associated', 'beginning', 'end'],
        'instantiation' => ['creation', 'associated'],
        'container' => ['existence', 'associated'],
        // An accession: the date it was accessioned, and the dates of the material received (CAAIS 3.1).
        'accession' => ['acquisition', 'creation', 'accumulation'],
    ],

    // The groups a relation type's pairs (relation_type_pairs) may name for a kind of entity: "agent" stands for
    // every kind of agent, person a person, group a family or corporate body (rico:Group). The relation types
    // themselves, what they connect and how they read, are rows (migration 2026_10_29_000100).
    'relation_kind_groups' => [
        'agent' => ['repository', 'agent'],
        'person' => ['agent:person'],
        'group' => ['repository', 'agent:family|corporate-body'],
        'position' => ['agent:position'],
    ],

    // The RiC-O 1.1 class the concepts of each kind of local vocabulary (concept-scheme-kind
    // vocabulary) are exported as, beside skos:Concept.
    'scheme_kinds' => [
        'subject' => 'https://www.ica.org/standards/RiC/ontology#Concept',
        'occupation-type' => 'https://www.ica.org/standards/RiC/ontology#OccupationType',
        'place-type' => 'https://www.ica.org/standards/RiC/ontology#PlaceType',
        'documentary-form-type' => 'https://www.ica.org/standards/RiC/ontology#DocumentaryFormType',
        'legal-status' => 'https://www.ica.org/standards/RiC/ontology#LegalStatus',
        'activity-type' => 'https://www.ica.org/standards/RiC/ontology#ActivityType',
        'container-type' => 'https://openric.org/ns/ext/v1#ContainerType',
        'storage-place-type' => 'https://www.ica.org/standards/RiC/ontology#PlaceType',
    ],

    // Description elements whose value is a list of ISO codes, as AtoM's language and script pick lists: language
    // (ISO 639) or script (ISO 15924). The codes are kept in one value, separated by spaces, in the language
    // zxx (no linguistic content), and named in the interface language (IsoCodes).
    'code_elements' => [
        'languages-of-material-codes' => 'language', 'scripts-of-material-codes' => 'script',
        'languages-of-description' => 'language', 'scripts-of-description' => 'script',
        'repository-languages' => 'language', 'repository-scripts' => 'script',
        'agent-languages' => 'language', 'agent-scripts' => 'script',
        'activity-languages' => 'language', 'activity-scripts' => 'script',
    ],

    // Description elements that are names (ADR 0006): what the description form
    // writes there is kept as rico:Name entities of this name type (name-type
    // vocabulary). An authorised name is single, one in each language; the others
    // take one name per line.
    'name_elements' => [
        'title' => 'authorised',
        'authorised-name' => 'authorised',
        'parallel-name' => 'parallel',
        'other-name' => 'other',
        'place-name' => 'authorised',
        'place-parallel-name' => 'parallel',
        'place-other-name' => 'other',
        'agent-authorised-name' => 'authorised',
        'agent-parallel-name' => 'parallel',
        'agent-standardised-name' => 'standardised',
        'agent-other-name' => 'other',
        'activity-name' => 'authorised',
        'activity-parallel-name' => 'parallel',
        'activity-other-name' => 'other',
        'rule-name' => 'authorised',
        'rule-parallel-name' => 'parallel',
        'rule-other-name' => 'other',
        'alternate-title' => 'other',
        'instantiation-title' => 'authorised',
        'container-name' => 'authorised',
        'container-other-name' => 'other',
        'accession-title' => 'authorised',
        'agreement-title' => 'authorised',
    ],

    // The roles a new institution starts with, by account-role template, with
    // their parent and their permissions on everything (* = every action of
    // every kind), after Heratio's and AtoM's standard groups. Read only when
    // an institution is installed; afterwards roles and permissions are data.
    'default_roles' => [
        'public' => ['parent' => null, 'grants' => ['repository' => ['read'], 'description' => ['read', 'read-reference', 'read-thumbnail'], 'authority' => ['read']]],
        'signed-in' => ['parent' => 'public', 'grants' => []],
        'administrator' => ['parent' => 'signed-in', 'grants' => '*'],
        'editor' => ['parent' => 'signed-in', 'grants' => [
            'institution' => ['make-offline-catalogues'],
            'repository' => ['read', 'create', 'update', 'publish'],
            'description' => ['read', 'create', 'update', 'delete', 'view-draft', 'publish', 'read-master', 'read-reference', 'read-thumbnail', 'review-proposals', 'review-access-requests'],
            'vocabulary' => ['create', 'update', 'publish'],
            'authority' => ['read', 'create', 'update', 'publish'],
            'storage' => ['read', 'create', 'update'],
            'accession' => ['read', 'create', 'update', 'delete'],
            'agreement' => ['read', 'create', 'update', 'delete'],
            'vendor' => ['read', 'create', 'update', 'delete'],
        ]],
        'contributor' => ['parent' => 'signed-in', 'grants' => [
            'repository' => ['read'],
            'description' => ['read', 'create', 'update', 'view-draft', 'read-reference', 'read-thumbnail'],
            'authority' => ['read', 'create', 'update'],
            'storage' => ['read'],
        ]],
        'translator' => ['parent' => 'signed-in', 'grants' => ['description' => ['read', 'view-draft', 'translate'], 'authority' => ['read']]],
    ],

    // Vocabularies every installation loads (`php artisan workspace:vocabulary:import --configured`).
    // Published OpenRiC vocabularies are used as they are, never copied into local ones
    // (logical model, section 2).
    'vocabularies' => [
        'https://openric.org/vocab/role-type.ttl',
        'https://openric.org/vocab/date-type.ttl',
        'https://openric.org/vocab/activity-type.ttl',
        'https://openric.org/vocab/rule-type.ttl',
    ],

    // Digital files (WS-007). Uploads larger than this are refused; nginx and PHP must allow
    // at least as much. The scanner is a ClamAV client run on every upload (clamdscan, which
    // uses the running daemon); empty, files are kept as not scanned.
    'max_upload_megabytes' => (int) env('WORKSPACE_MAX_UPLOAD_MB', 60),
    'object_store' => env('WORKSPACE_OBJECT_STORE'),

    // Checks of workspace:preflight an installation waives, comma-separated (roadmap phase 23): a demonstration
    // instance that sends no mail waives "mail". A waived check is still shown when deploying.
    'preflight_waive' => env('WORKSPACE_PREFLIGHT_WAIVE', ''),

    // A demonstration installation's public account (after Heratio's demo): shown on the sign-in page, an administrator,
    // kept from being changed, disabled or deleted, and its installation reset each night (bin/demo-reset). Unset on any
    // real installation: then nothing of it exists.
    'demo_account' => [
        'email' => env('WORKSPACE_DEMO_EMAIL'),
        'password' => env('WORKSPACE_DEMO_PASSWORD'),
    ],
    'virus_scanner' => env('WORKSPACE_VIRUS_SCANNER', 'clamdscan'),
    // Format identification against PRONOM (roadmap phase 15a): Siegfried's sf command; empty, files are left unidentified.
    'siegfried' => env('WORKSPACE_SIEGFRIED', 'sf'),
    // Blender, which makes a 3D model's GLB viewing copy, thumbnail and turntable (roadmap phase 21); empty, none are made.
    'blender' => env('WORKSPACE_BLENDER', 'blender'),

    // Every outside program runs in a session of its own under these limits (App\Support\LimitedProcess; R1 hardening of
    // 7 November 2026): its address space, CPU seconds and largest file. Measured on Ubuntu 24.04: Siegfried, ImageMagick,
    // Ghostscript, FFmpeg and LibreOffice all convert ordinary files within 1 GiB; the budgets leave room for large ones.
    'process_limits' => [
        'enabled' => env('WORKSPACE_PROCESS_LIMITS', true),
        'default' => ['memory_mb' => 2048, 'cpu_seconds' => 900, 'file_mb' => 8192],
        'tools' => [
            'libreoffice' => ['memory_mb' => 4096],
            'blender' => ['memory_mb' => 4096, 'cpu_seconds' => 1800],
            'ffmpeg' => ['memory_mb' => 4096, 'cpu_seconds' => 7200, 'file_mb' => 65536],
            'tar' => ['memory_mb' => 512, 'cpu_seconds' => 7200, 'file_mb' => 65536],
            '7z' => ['memory_mb' => 1024, 'cpu_seconds' => 7200, 'file_mb' => 65536],
            'rsync' => ['memory_mb' => 1024, 'cpu_seconds' => 86400, 'file_mb' => 1048576],
        ],
    ],

    // What an archive the Workspace unpacks may hold (an Archivematica DIP, a BagIt package, an import ZIP): its files
    // together, uncompressed, and how many. A larger one is refused before anything is written.
    'archive_limits' => [
        'max_bytes' => (int) env('WORKSPACE_ARCHIVE_MAX_BYTES', 50 * 1024 ** 3),
        'max_entries' => (int) env('WORKSPACE_ARCHIVE_MAX_ENTRIES', 200000),
    ],

    // Whether a separate worker, without network, runs the files queue (deploy/systemd/openric-workspace-files.service).
    // Until it is installed the scheduler's worker runs the files queue too, as before.
    'files_worker' => env('WORKSPACE_FILES_WORKER', false),

    // A copy of AtoM's uploads folder (the one holding r/), from which an import of
    // archival descriptions takes the file each digitalObjectURI names; empty, none is.
    'import_files' => env('WORKSPACE_IMPORT_FILES'),

    // Watched folders (roadmap phase 22a): the one folder on the server under which every watched folder lies, an FTP
    // or SFTP drop among them, and how long a file must be left unchanged before it is taken in.
    'intake_root' => env('WORKSPACE_INTAKE_ROOT'),
    'intake_settle_seconds' => (int) env('WORKSPACE_INTAKE_SETTLE_SECONDS', 60),

    // Operations (roadmap phase 12a): the accounts, by email, that see the installation as a whole on the operations page
    // (the queue, failed jobs, disks), comma-separated; empty, whoever manages the only institution does. The bearer
    // token a monitor sends to read /metrics (empty, /metrics is not served), and the addresses it may come from.
    // The experimental modules this installation offers, comma-separated, or "all" (MODULES.md): none unless named.
    'modules' => env('WORKSPACE_MODULES', ''),
    'operators' => env('WORKSPACE_OPERATORS', ''),
    'metrics_token' => env('WORKSPACE_METRICS_TOKEN', ''),
    'metrics_ips' => env('WORKSPACE_METRICS_IPS', ''),

    // The SPARQL endpoint of the published RiC-O (roadmap phase 16e): an Apache Jena Fuseki server and the dataset the
    // Workspace keeps there, fed only with what is published; its user and password may update the dataset. Off while
    // no address is set. The public query endpoint is /sparql, which forwards queries only, never updates.
    'sparql' => [
        'url' => env('WORKSPACE_SPARQL_URL', ''),
        'dataset' => env('WORKSPACE_SPARQL_DATASET', 'openric-workspace'),
        'user' => env('WORKSPACE_SPARQL_USER', ''),
        'password' => env('WORKSPACE_SPARQL_PASSWORD', ''),
        'timeout_seconds' => (int) env('WORKSPACE_SPARQL_TIMEOUT', 15),
    ],

    // The bundled vocabularies an institution may add its own terms to, and hide terms of, in the Dropdown manager (roadmap
    // phase 20d). Every bundled vocabulary may be relabelled, reordered and given a default; only these may grow or
    // shrink, because no code relies on their terms and no standard fixes them (DropdownsTest checks the first).
    'open_vocabularies' => ['accession-resource-type', 'acquisition-type', 'agreement-permission', 'agreement-restriction-type', 'agreement-right', 'agreement-type',
        'analysis-code-kind', 'appraisal-significance', 'attachment-category', 'breach-severity', 'breach-type', 'capacity-unit', 'claim-evidence-type', 'condition-grade',
        'cultural-property-status', 'deaccession-scope', 'equipment-type', 'identity-document-type', 'lecture-media-type', 'link-type', 'processing-priority',
        'processing-status', 'provenance-acquisition-type', 'provenance-current-status', 'provenance-custody-type', 'provenance-research-status',
        'reminder-type', 'repository-type', 'request-queue-type', 'seat-type', 'storage-security-level', 'valuation-method'],

    // The AI gateway (roadmap phase 17): every model call goes through ai.theahg.co.za, never to a node directly. With no
    // key, every AI feature says it is not set up. The vision models read printed pages unless an institution names others.
    'ai' => ['gateway_url' => rtrim((string) env('AI_GATEWAY_URL', 'https://ai.theahg.co.za/ai/v1'), '/'), 'gateway_key' => (string) env('AI_GATEWAY_KEY', ''),
        'timeout' => (int) env('AI_GATEWAY_TIMEOUT', 180), 'ocr_model' => env('AI_OCR_MODEL', 'qwen2.5vl:7b-ctx16k'), 'ocr_fallback_model' => env('AI_OCR_FALLBACK_MODEL', 'qwen3.6:27b'), 'chat_model' => env('AI_CHAT_MODEL', 'qwen3:8b'),
        // How long the catalogue assistant's conversations are kept, for an institution that has not set its own period (Dr Johan Pieterse, 27 November 2026: 90 days).
        'chat_retention_days' => (int) env('AI_CHAT_RETENTION_DAYS', 90),
        // The languages a description may be translated into through the gateway's NLLB-200 route (Heratio's
        // LanguageOptions::translationTargets): South Africa's eleven official languages, two more of the region, and seven others.
        'translation_targets' => ['en', 'af', 'zu', 'xh', 'st', 'tn', 'nso', 'ts', 'ss', 've', 'nr', 'nd', 'sn', 'nl', 'fr', 'de', 'es', 'pt', 'sw', 'ar', 'it']],

    // The Help Center's guides (roadmap phase 20b): Markdown files read in whenever they change.
    'help_directory' => env('WORKSPACE_HELP_DIRECTORY', ''),

    // ResourceSync (phase 16e), as Heratio's ahg-resourcesync: the change list's horizon in days, and the size of a page.
    'resourcesync' => ['changelist_days' => (int) env('RESOURCESYNC_CHANGELIST_DAYS', 30), 'page_size' => (int) env('RESOURCESYNC_PAGE_SIZE', 1000)],

    // Webhooks (roadmap phase 22c) post only to hosts that resolve to public addresses; tests, which post to fake hosts, switch the look-up off.
    'webhooks_check_hosts' => (bool) env('WORKSPACE_WEBHOOKS_CHECK_HOSTS', true),
    // Where security.txt sends a finder: the institution's own mailto: or https: address (audit of 4 December 2026).
    'security_contact' => env('WORKSPACE_SECURITY_CONTACT') ?: 'https://github.com/openric/workspace/security/advisories/new',

    // The OAI-PMH adminEmail when no repository gives a contact email (Export-Only).
    'oai_admin_email' => env('WORKSPACE_OAI_ADMIN_EMAIL'),

    // Email delivery (roadmap phase 7). The mail provider's bounce and complaint webhook,
    // POST /webhooks/email/bounce, is signed with this secret (an HMAC-SHA256 of the body in
    // X-AHG-Signature); empty, every call is refused. The provider is found from the payload,
    // or forced here: postmark, ses, sparkpost, mailgun or generic.
    'email_bounce_secret' => env('WORKSPACE_EMAIL_BOUNCE_SECRET'),
    'email_bounce_provider' => env('WORKSPACE_EMAIL_BOUNCE_PROVIDER'),

    // Usage statistics (roadmap phase 8): days the raw usage events are kept, as PSIS's retention_days; the daily
    // counts made from them are kept for good. The events hold no address, so this limits size, not exposure.
    'usage_retention_days' => (int) env('WORKSPACE_USAGE_RETENTION_DAYS', 90),

    // The time zone the times of scheduled reports are given in (roadmap phase 8).
    'timezone' => env('WORKSPACE_TIMEZONE', 'Africa/Johannesburg'),
];
