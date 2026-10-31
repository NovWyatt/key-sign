<?php

namespace Tests\Feature;

use App\Exceptions\ProposalException;
use App\Services\AttachmentStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

class AttachmentTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('key-sign.attachments.disk'));
        $this->seedRules();
    }

    public function test_a_real_pdf_is_moved_next_to_its_proposal_and_hashed(): void
    {
        $requester = $this->user();
        $draft = $this->draft($requester, $this->project($requester), 2_000_000, withQuotation: false);
        Storage::disk('local')->put('proposals/tmp/abc.pdf', $this->minimalPdf());

        $attachment = app(AttachmentStorage::class)->register($draft, $requester, 'proposals/tmp/abc.pdf', 'C:\\fakepath\\Báo giá bơm.pdf');

        $this->assertSame("proposals/{$draft->id}/abc.pdf", $attachment->path);
        $this->assertSame('Báo giá bơm.pdf', $attachment->original_name);
        $this->assertSame('application/pdf', $attachment->mime);
        $this->assertSame(hash('sha256', $this->minimalPdf()), $attachment->sha256);
        Storage::disk('local')->assertExists($attachment->path);
        Storage::disk('local')->assertMissing('proposals/tmp/abc.pdf');
    }

    public function test_a_file_whose_content_does_not_match_its_extension_is_refused_and_deleted(): void
    {
        $requester = $this->user();
        $draft = $this->draft($requester, $this->project($requester), 2_000_000, withQuotation: false);
        Storage::disk('local')->put('proposals/tmp/evil.pdf', '<?php system($_GET["c"]);');

        $this->assertRefused(fn () => app(AttachmentStorage::class)->register($draft, $requester, 'proposals/tmp/evil.pdf', 'bao-gia.pdf'), 'không đúng định dạng');
        Storage::disk('local')->assertMissing('proposals/tmp/evil.pdf');
        $this->assertSame(0, $draft->attachments()->count());
    }

    public function test_extensions_outside_the_allow_list_are_refused(): void
    {
        $requester = $this->user();
        $draft = $this->draft($requester, $this->project($requester), 2_000_000, withQuotation: false);
        Storage::disk('local')->put('proposals/tmp/page.html', '<html><script>alert(1)</script></html>');

        $this->assertRefused(fn () => app(AttachmentStorage::class)->register($draft, $requester, 'proposals/tmp/page.html', 'page.html'), 'Chỉ nhận file');
        Storage::disk('local')->assertMissing('proposals/tmp/page.html');
    }

    public function test_only_people_who_can_see_the_proposal_can_open_its_files(): void
    {
        $requester = $this->user();
        $outsider = $this->user();
        $draft = $this->draft($requester, $this->project($requester), 2_000_000, withQuotation: false);
        Storage::disk('local')->put('proposals/tmp/q.pdf', $this->minimalPdf());
        $attachment = app(AttachmentStorage::class)->register($draft, $requester, 'proposals/tmp/q.pdf', 'q.pdf');

        $this->get($attachment->url())->assertRedirect('/login');

        $this->actingAs($requester)->get($attachment->url())
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");

        $this->actingAs($requester)->get($attachment->url(download: true))
            ->assertOk()
            ->assertDownload('q.pdf');

        $this->actingAs($outsider)->get($attachment->url())->assertForbidden();
    }

    private function assertRefused(callable $action, string $expectedMessage): void
    {
        try {
            $action();
        } catch (ProposalException $e) {
            $this->assertStringContainsString($expectedMessage, $e->getMessage());

            return;
        }

        $this->fail("Lẽ ra phải bị từ chối ({$expectedMessage}).");
    }
}
