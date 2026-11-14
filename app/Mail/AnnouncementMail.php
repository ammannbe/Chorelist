<?php

namespace App\Mail;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

/**
 * Email of an announcement (App\Jobs\SendAnnouncementBatch sends it within the queued batch, so it is no
 * ShouldQueue). body_html is sanitized by the AccountManager. Signed unsubscribe link plus List-Unsubscribe
 * (one-click, RFC 8058).
 */
class AnnouncementMail extends Mailable
{
    public function __construct(public Announcement $announcement, public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->announcement->text('title', $this->language()));
    }

    public function content(): Content
    {
        $locale = $this->language();

        return new Content(
            markdown: 'mail.announcement',
            text: 'mail.announcement-text',
            with: [
                'title' => $this->announcement->text('title', $locale),
                'bodyHtml' => $this->announcement->text('body_html', $locale),
                'bodyText' => self::plainText($this->announcement->text('body_html', $locale)),
                'link' => $this->announcement->link,
                'imageUrl' => $this->announcement->image_url,
                'unsubscribeUrl' => self::unsubscribeUrl($this->user),
            ],
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.self::unsubscribeUrl($this->user).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    /**
     * Signed, without expiry: the link of an old mail still works.
     */
    public static function unsubscribeUrl(User $user): string
    {
        return URL::signedRoute('announcements.unsubscribe', ['user' => $user->id]);
    }

    /**
     * The text version of the mail: body_html without tags, paragraphs kept.
     */
    public static function plainText(string $html): string
    {
        $text = preg_replace(['#<br\s*/?>#i', '#</(p|div|h[1-6]|li|blockquote|pre)>#i', '#<li[^>]*>#i'], ["\n", "\n\n", '- '], $html) ?? $html;

        return trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)) ?? '');
    }

    private function language(): string
    {
        return $this->locale ?? $this->user->preferredLocale() ?? (string) config('app.locale');
    }
}
