<?php

// OpenRiC Workspace - security tester's pack: a second institution on a test install, so that what must stay apart
// between institutions can be tried. Not for an install holding real records. Run from the install's folder, as the
// web server's user:
//
//   sudo -u www-data SECOND_HOST=hills.test SECOND_EMAIL=tester@hills.test php artisan tinker governance/packs/second-institution.php
//
// It prints the second administrator's password once. Point SECOND_HOST at the same server (a hosts entry and a second
// nginx server_name), since each institution is served on its own host. Plain PHP the tinker shell runs; nothing here
// is part of the application.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Audit\AuditLog;
use App\Description\RepositoryService;
use App\Models\Institution;
use App\Support\Vocab;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$host = getenv('SECOND_HOST') ?: 'hills.test';
$email = getenv('SECOND_EMAIL') ?: 'tester@'.$host;
if (Institution::where('base_iri', 'https://'.$host)->exists()) {
    echo "An institution on https://$host exists already.\n";

    return;
}
$password = Str::password(24);
DB::transaction(function () use ($host, $email, $password) {
    $institution = Institution::create(['name' => 'Hillside Test Archives (security test)', 'base_iri' => 'https://'.$host]);
    app(RepositoryService::class)->create($institution, 'Hillside Test Archives', 'en');
    app(RoleService::class)->seedDefaults($institution);
    $admin = app(AccountService::class)->create($institution, 'Hillside tester', $email, $password);
    app(AccountService::class)->grantTemplateRole($admin, 'administrator');
    AuditLog::record(Vocab::action('install'), $institution, null, ['administrator' => $admin->email, 'purpose' => 'security test']);
});
echo "Second institution on https://$host; administrator $email, password (shown once): $password\n";
