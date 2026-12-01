<?php

namespace App\Modules\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A branded, plain e-mail. Carries only primitives (no models), so the queued job never
 * needs database access and therefore never needs a tenant context.
 */
final class WorkspaceMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(
        public string $workspaceName,
        public string $subjectLine,
        public string $greeting,
        public array $lines,
        public ?string $actionText = null,
        public ?string $actionUrl = null,
        public ?string $logoUrl = null,
        public string $accent = '#1D4ED8',
    ) {
        $this->onQueue('notifications');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->subjectLine} — {$this->workspaceName}");
    }

    public function content(): Content
    {
        $e = fn (string $v) => htmlspecialchars($v, ENT_QUOTES);
        $paragraphs = implode('', array_map(fn ($l) => '<p style="margin:0 0 14px">'.$e($l).'</p>', $this->lines));
        $button = $this->actionUrl
            ? '<p style="margin:22px 0"><a href="'.$e($this->actionUrl).'" style="background:'.$e($this->accent).';color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px;display:inline-block">'.$e((string) $this->actionText).'</a></p><p style="font-size:12px;color:#64748B;word-break:break-all">'.$e($this->actionUrl).'</p>'
            : '';
        $logo = $this->logoUrl ? '<img src="'.$e($this->logoUrl).'" alt="" height="28" style="display:block;margin-bottom:12px">' : '';

        $html = <<<HTML
<!doctype html><html><body style="margin:0;background:#F8FAFC;font-family:Inter,Segoe UI,Arial,sans-serif;color:#0F172A">
<div style="max-width:560px;margin:0 auto;padding:28px 20px">
  <div style="background:#fff;border:1px solid #E2E8F0;border-radius:10px;padding:26px">
    {$logo}<p style="margin:0 0 18px;font-size:13px;color:#475569">{$e($this->workspaceName)}</p>
    <p style="margin:0 0 14px;font-size:16px;font-weight:600">{$e($this->greeting)}</p>
    {$paragraphs}{$button}
  </div>
  <p style="font-size:12px;color:#64748B;margin-top:14px">You received this because of your account in the {$e($this->workspaceName)} workspace.</p>
</div></body></html>
HTML;


        return new Content(htmlString: $html, text: null, markdown: null);
    }
}
