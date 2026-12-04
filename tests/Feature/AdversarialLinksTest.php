<?php

// OpenRiC Workspace - adversarial tests of what crosses between institutions and past a link's limits (roadmap R1, the
// item the external audit of 8 November 2026 asked for before the security tester's pack): signed addresses (every
// link an institution issues), caches, IIIF and its derived images, and background jobs. Each test is an attack that
// must fail; a pass is the attack refused.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\InstantiationService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Iiif\Auth;
use App\Jobs\JobsService;
use App\Models\Concept;
use App\Models\DigitalFile;
use App\Models\FavouriteFolder;
use App\Models\Institution;
use App\Models\OfflineCatalogue;
use App\Models\OfflineCatalogueShare;
use App\Models\RecordResource;
use App\Models\RepatriationMessage;
use App\Models\User;
use App\Repatriation\Claims;
use App\Repatriation\Dialogue;
use App\Reports\ReportBuilder;
use App\Reports\ReportDelivery;
use App\Research\Bibliographies;
use App\Research\Favourites;
use App\Research\ShareLinks;
use App\Rights\Embargoes;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Imagick;
use ImagickPixel;
use InvalidArgumentException;
use Tests\TestCase;

class AdversarialLinksTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://archives.example.org';

    private const OTHER = 'https://hills.example.org';

    private const LEVEL = Vocab::BASE.'level-of-description/';

    private string $store;

    private Institution $river;

    private Institution $hill;

    private User $admin;

    private User $editor;

    private User $otherAdmin;

    private RecordResource $fonds;

    private RecordResource $letter;

    private RecordResource $draft;

    private RecordResource $embargoed;

    private RecordResource $hillRecord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = sys_get_temp_dir().'/workspace-adversarial-'.bin2hex(random_bytes(6));
        config(['workspace.object_store' => $this->store]);
        Mail::fake();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));

        $this->river = Institution::create(['name' => 'Riverside Archives', 'base_iri' => self::SITE]);
        app(RoleService::class)->seedDefaults($this->river);
        $this->admin = app(AccountService::class)->create($this->river, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $this->editor = app(AccountService::class)->create($this->river, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'administrator');
        $records = app(RecordService::class);
        $holder = app(RepositoryService::class)->create($this->river, 'Riverside Archives', 'en', 'RA');
        $this->fonds = $records->create($this->river, self::LEVEL.'fonds', 'Parish council records', 'en', null, $holder, 'PC');
        $this->letter = $records->create($this->river, self::LEVEL.'item', 'Letter about the parish bridge', 'en', $this->fonds, null, '1');
        $this->draft = $records->create($this->river, self::LEVEL.'item', 'Unpublished minutes of the sewage committee', 'en', $this->fonds, null, '2');
        $this->embargoed = $records->create($this->river, self::LEVEL.'item', 'Embargoed valuation roll of the farms', 'en', $this->fonds, null, '3');
        // Uploaded before publishing, which publishes a record's instantiations with it.
        foreach (['letter', 'draft', 'embargoed'] as $which) {
            app(InstantiationService::class)->upload($this->$which, $this->image(), "$which.png", 'en', 'Scan', null, 'online', $this->admin);
        }
        foreach ([$holder, $this->fonds, $this->letter, $this->embargoed] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->admin);
        }
        app(Embargoes::class)->impose($this->embargoed, ['type' => 'full', 'reason' => 'privacy'], false, $this->admin);

        $this->hill = Institution::create(['name' => 'Hillside Archives', 'base_iri' => self::OTHER]);
        app(RoleService::class)->seedDefaults($this->hill);
        $this->otherAdmin = app(AccountService::class)->create($this->hill, 'Other admin', 'other@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->otherAdmin, 'administrator');
        $hillHolder = app(RepositoryService::class)->create($this->hill, 'Hillside Archives', 'en', 'HA');
        $this->hillRecord = $records->create($this->hill, self::LEVEL.'item', 'Hillside farm diary', 'en', null, $hillHolder, 'HD');
        app(InstantiationService::class)->upload($this->hillRecord, $this->image(), 'diary.png', 'en', 'Scan', null, 'online', $this->otherAdmin);
        app(PublicationService::class)->apply($hillHolder, 'publish', null, false, $this->otherAdmin);
        app(PublicationService::class)->apply($this->hillRecord, 'publish', null, false, $this->otherAdmin);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->store)) {
            exec('rm -rf '.escapeshellarg($this->store));
        }
        parent::tearDown();
    }

    private function image(): string
    {
        $image = new Imagick;
        $image->newImage(60, 40, new ImagickPixel('#d8c9a3'));
        $image->setImageFormat('png');
        $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $image->getImageBlob());

        return $path;
    }

    private function file(RecordResource $record, string $use = 'master'): DigitalFile
    {
        return $record->instantiations()->firstOrFail()->file($use) ?? $this->fail("no $use file for {$record->id}");
    }

    public function test_a_share_link_opens_on_its_own_site_only_and_is_not_counted_elsewhere(): void
    {
        [$link, $token] = app(ShareLinks::class)->issue($this->admin, $this->draft, ['allows_download' => true]);
        $file = $this->file($this->draft);

        // On another institution's site the link does not exist: no record, no file, nothing counted or logged.
        $this->get(self::OTHER."/shared/$token")->assertNotFound()->assertDontSee('sewage committee');
        $this->get(self::OTHER."/shared/$token/files/{$file->id}")->assertNotFound();
        $this->assertSame(0, $link->fresh()->access_count);
        $this->assertSame(0, $link->events()->count());

        // On its own site it opens the draft, as its issuer may read it.
        $this->get(self::SITE."/shared/$token")->assertOk()->assertSee('sewage committee');
        $this->assertSame(1, $link->fresh()->access_count);
        $this->get(self::SITE."/shared/$token/files/{$file->id}")->assertOk();
    }

    public function test_a_share_link_never_sends_another_records_file_nor_one_withheld_since(): void
    {
        [, $token] = app(ShareLinks::class)->issue($this->admin, $this->letter, ['allows_download' => true]);
        // A file of another record of the same institution, and one of another institution, by the letter's token.
        $this->get(self::SITE."/shared/$token/files/{$this->file($this->draft)->id}")->assertNotFound();
        $this->get(self::SITE."/shared/$token/files/{$this->file($this->hillRecord)->id}")->assertNotFound();
        $this->get(self::SITE."/shared/$token/files/{$this->file($this->letter)->id}")->assertOk();

        // A link that does not allow downloads sends no file, even of its own record.
        [, $viewOnly] = app(ShareLinks::class)->issue($this->admin, $this->letter, []);
        $this->get(self::SITE."/shared/$viewOnly/files/{$this->file($this->letter)->id}")->assertNotFound();
    }

    public function test_a_revoked_expired_or_used_up_share_link_opens_nothing(): void
    {
        $links = app(ShareLinks::class);
        [$revoked, $a] = $links->issue($this->admin, $this->letter, []);
        $links->revoke($this->admin, $revoked, 'sent to the wrong person');
        $this->get(self::SITE."/shared/$a")->assertStatus(410)->assertDontSee('parish bridge');

        [$expired, $b] = $links->issue($this->admin, $this->letter, []);
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get(self::SITE."/shared/$b")->assertStatus(410)->assertDontSee('parish bridge');

        [, $c] = $links->issue($this->admin, $this->letter, ['max_access' => 1]);
        $this->get(self::SITE."/shared/$c")->assertOk();
        $this->get(self::SITE."/shared/$c")->assertStatus(410)->assertDontSee('parish bridge');

        // A token never issued, and one a character off, are simply not found.
        $this->get(self::SITE.'/shared/'.str_repeat('A', 48))->assertNotFound();
        $this->get(self::SITE.'/shared/'.substr($c, 0, 47).($c[47] === 'a' ? 'b' : 'a'))->assertNotFound();
    }

    public function test_a_share_link_opens_no_more_than_its_issuer_may_read_now(): void
    {
        [, $token] = app(ShareLinks::class)->issue($this->editor, $this->draft, ['allows_download' => true]);
        $this->get(self::SITE."/shared/$token")->assertOk();
        // The issuer leaves: the link stops with their reading.
        app(AccountService::class)->disable($this->editor, $this->admin);
        $this->get(self::SITE."/shared/$token")->assertStatus(410)->assertDontSee('sewage committee');
        $this->get(self::SITE."/shared/$token/files/{$this->file($this->draft)->id}")->assertStatus(410);
    }

    public function test_every_other_kind_of_shared_link_opens_on_its_own_institutions_site_only(): void
    {
        // A built report.
        $report = app(ReportBuilder::class)->create($this->admin, ['name' => 'Holdings by decade', 'source' => 'record']);
        [$share, $reportToken] = app(ReportDelivery::class)->share($report, 7, $this->admin);
        $this->get(self::OTHER."/shared/reports/$reportToken")->assertNotFound();
        $this->assertSame(0, (int) $share->fresh()->opened);
        $this->get(self::SITE."/shared/reports/$reportToken")->assertOk()->assertSee('Holdings by decade');

        // A bibliography.
        $bibliography = app(Bibliographies::class)->save($this->admin, ['name' => 'Sources on the bridge']);
        $bibliographyToken = app(Bibliographies::class)->share($this->admin, $bibliography, true);
        $this->get(self::OTHER."/bibliographies/shared/$bibliographyToken")->assertNotFound();
        $this->get(self::SITE."/bibliographies/shared/$bibliographyToken")->assertOk()->assertSee('Sources on the bridge');

        // A favourites folder: not found, and the visit not counted, elsewhere.
        $folder = app(Favourites::class)->saveFolder($this->admin, ['name' => 'Bridge papers']);
        $folderToken = app(Favourites::class)->share($this->admin, $folder, 7);
        $this->get(self::OTHER."/favourites/shared/$folderToken")->assertNotFound();
        $this->assertSame(0, (int) FavouriteFolder::findOrFail($folder->id)->share_access_count);
        $this->get(self::SITE."/favourites/shared/$folderToken")->assertOk()->assertSee('Bridge papers');

        // A repatriation claim's shared record: nothing shown, and nothing written, elsewhere.
        $claim = app(Claims::class)->register($this->letter, ['claimant_community' => 'Valley people'], $this->admin);
        [, $claimToken] = app(Dialogue::class)->grant($claim, ['grantee_role' => 'claimant'], $this->admin);
        $this->get(self::OTHER."/repatriation/shared/$claimToken")->assertOk()->assertDontSee('Valley people');
        $before = RepatriationMessage::count();
        $this->post(self::OTHER."/repatriation/shared/$claimToken", ['body' => 'Posted through another site'])->assertOk();
        $this->assertSame($before, RepatriationMessage::count());
        $this->get(self::SITE."/repatriation/shared/$claimToken")->assertOk()->assertSee('Valley people');

        // An offline catalogue: not found, and not counted against its limit, elsewhere.
        $catalogue = OfflineCatalogue::create(['institution_id' => $this->river->id, 'user_id' => $this->admin->id, 'title' => 'Everything',
            'mode_id' => Concept::where('iri', Vocab::BASE.'offline-catalogue-mode/read-only')->value('id'), 'status_id' => Concept::where('iri', Vocab::BASE.'job-status/completed')->value('id')]);
        $offlineToken = str_repeat('Q', 48);
        $offline = OfflineCatalogueShare::create(['offline_catalogue_id' => $catalogue->id, 'token_hash' => hash('sha256', $offlineToken), 'created_by_id' => $this->admin->id]);
        $this->get(self::OTHER."/offline-catalogues/shared/$offlineToken")->assertNotFound();
        $this->assertSame(0, (int) $offline->fresh()->download_count);
        $this->get(self::SITE."/offline-catalogues/shared/$offlineToken");
        $this->assertSame(1, (int) $offline->fresh()->download_count);
    }

    public function test_an_iiif_access_token_reaches_only_its_own_institutions_files(): void
    {
        $token = app(Auth::class)->issue($this->admin);
        $withheld = $this->file($this->embargoed);
        // Its own institution's withheld file: the administrator may have it.
        $this->getJson(self::SITE."/iiif/auth/probe/{$withheld->id}", ['Authorization' => "Bearer $token"])->assertJsonPath('status', 200);
        // Another institution's file, asked with that token on either site: refused.
        $theirs = $this->file($this->hillRecord);
        $this->getJson(self::OTHER."/iiif/auth/probe/{$theirs->id}", ['Authorization' => "Bearer $token"])->assertJsonPath('status', 401);
        $this->getJson(self::SITE."/iiif/auth/probe/{$theirs->id}", ['Authorization' => "Bearer $token"])->assertJsonPath('status', 401);
        // No token, a made-up one, and a disabled account's: refused.
        $this->getJson(self::SITE."/iiif/auth/probe/{$withheld->id}")->assertJsonPath('status', 401);
        $this->getJson(self::SITE."/iiif/auth/probe/{$withheld->id}", ['Authorization' => 'Bearer '.str_repeat('x', 48)])->assertJsonPath('status', 401);
        $editorToken = app(Auth::class)->issue($this->editor);
        app(AccountService::class)->disable($this->editor, $this->admin);
        $this->getJson(self::SITE."/iiif/auth/probe/{$withheld->id}", ['Authorization' => "Bearer $editorToken"])->assertJsonPath('status', 401);
    }

    public function test_derived_images_follow_their_record_and_institution(): void
    {
        foreach (['thumbnail', 'reference'] as $use) {
            $own = $this->file($this->letter, $use);
            $this->get(self::SITE."/discover/files/{$own->id}")->assertOk();
            // The same copy asked for on another institution's site.
            $this->get(self::OTHER."/discover/files/{$own->id}")->assertNotFound();
            // The copies of a draft and of an embargoed record are as closed as their masters.
            $this->get(self::SITE."/discover/files/{$this->file($this->draft, $use)->id}")->assertNotFound();
            $this->get(self::SITE."/discover/files/{$this->file($this->embargoed, $use)->id}")->assertNotFound();
        }
        // The manifests: none for the draft or the embargoed record; the letter's names no file of theirs.
        $this->get(self::SITE."/iiif/records/{$this->draft->id}/manifest")->assertNotFound();
        $manifest = $this->get(self::SITE."/iiif/records/{$this->letter->id}/manifest")->assertOk()->getContent();
        foreach (['draft', 'embargoed'] as $which) {
            foreach (['master', 'reference', 'thumbnail'] as $use) {
                $this->assertStringNotContainsString($this->file($this->$which, $use)->id, $manifest);
            }
        }
    }

    public function test_cached_and_sent_files_carry_nothing_a_shared_cache_may_keep(): void
    {
        [, $token] = app(ShareLinks::class)->issue($this->admin, $this->letter, ['allows_download' => true]);
        foreach ([self::SITE."/discover/files/{$this->file($this->letter, 'reference')->id}", self::SITE."/shared/$token/files/{$this->file($this->letter)->id}"] as $address) {
            $response = $this->get($address)->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        }
        // A page for a signed-in account is kept by no cache, so Back after Log out cannot show it.
        $staff = $this->actingAs($this->admin)->get(self::SITE."/records/{$this->draft->id}")->assertOk();
        $this->assertStringContainsString('no-store', (string) $staff->headers->get('Cache-Control'));
    }

    public function test_the_public_explorer_built_for_a_signed_in_account_is_still_the_publics(): void
    {
        // Built (and cached) first while an administrator, who may read the draft, is signed in.
        $this->actingAs($this->admin)->get(self::SITE."/discover/records/{$this->fonds->id}/explorer")->assertOk()->assertDontSee('sewage committee');
        auth()->logout();
        $this->get(self::SITE."/discover/records/{$this->fonds->id}/explorer")->assertOk()->assertDontSee('sewage committee')->assertDontSee('valuation roll');
        // The same fonds asked for on another institution's site is not there.
        $this->get(self::OTHER."/discover/records/{$this->fonds->id}/explorer")->assertNotFound();
    }

    public function test_the_security_testers_second_institution_script_makes_one_apart_and_only_once(): void
    {
        putenv('SECOND_HOST=third.example.org');
        putenv('SECOND_EMAIL=tester@third.example.org');
        try {
            ob_start();
            require base_path('governance/packs/second-institution.php');
            $said = (string) ob_get_clean();
            ob_start();
            require base_path('governance/packs/second-institution.php');
            $again = (string) ob_get_clean();
        } finally {
            putenv('SECOND_HOST');
            putenv('SECOND_EMAIL');
        }
        $third = Institution::where('base_iri', 'https://third.example.org')->sole();
        $this->assertStringContainsString('password (shown once)', $said);
        $this->assertStringContainsString('exists already', $again);
        $tester = User::where('email', 'tester@third.example.org')->sole();
        $this->assertSame($third->id, $tester->institution_id);
        // Its administrator reaches nothing of Riverside's, on either host.
        $this->actingAs($tester)->get(self::SITE."/records/{$this->draft->id}")->assertNotFound();
        $this->actingAs($tester)->get("https://third.example.org/records/{$this->draft->id}")->assertNotFound();
    }

    public function test_another_institutions_jobs_are_not_found_and_a_job_never_takes_another_institutions_object(): void
    {
        $jobs = app(JobsService::class);
        $job = $jobs->create($this->river->id, 'viewing-copies', 'Viewing copies of letter.png, again', $this->admin, $this->letter);
        $this->actingAs($this->otherAdmin);
        $this->get(self::OTHER."/jobs/{$job->id}")->assertNotFound();
        $this->post(self::OTHER."/jobs/{$job->id}/cancel")->assertNotFound();
        $this->get(self::OTHER.'/jobs')->assertOk()->assertDontSee('Viewing copies of letter.png, again');
        $this->get(self::OTHER.'/jobs/export.csv')->assertOk()->assertDontSee('letter.png');
        $this->assertSame('pending', $job->fresh()->status->notation);

        // A job of one institution for another's object, or asked by another's account, is never made.
        foreach ([[$this->hill->id, $this->admin, null], [$this->hill->id, null, $this->letter], [$this->river->id, $this->otherAdmin, $this->letter]] as [$for, $by, $subject]) {
            try {
                $jobs->create($for, 'viewing-copies', 'Crossed', $by, $subject);
                $this->fail('a job crossed institutions');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        // Asking for one through the pages: another institution's instantiation is not found.
        $instantiation = $this->letter->instantiations()->firstOrFail();
        $this->post(self::OTHER."/instantiations/{$instantiation->id}/read-text")->assertNotFound();
    }
}
