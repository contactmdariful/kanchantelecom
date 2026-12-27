<?php

namespace App\Services\Org;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Sends mail through the mail server the owner set up. */
class OrganizationMailer
{
    public static function settings(): ?object
    {
        return DB::table('organization_settings')->where('id', 1)->first();
    }

    public function ready(): bool
    {
        $s = self::settings();

        return (bool) ($s && $s->smtp_enabled && $s->smtp_host && $s->smtp_port && $s->mail_from_address);
    }

    /** The address people use to open the app, for links inside mail. */
    public function siteUrl(): string
    {
        return rtrim((string) (self::settings()?->site_url ?: config('app.url')), '/');
    }

    /** @throws \Throwable when the server refuses the message */
    public function send(string $to, string $subject, string $text): void
    {
        $s = self::settings();
        if (! $this->ready()) {
            throw new \RuntimeException('Email is not set up.');
        }

        $mailer = Mail::build([
            'transport' => 'smtp',
            'host' => $s->smtp_host,
            'port' => (int) $s->smtp_port,
            'scheme' => $s->smtp_encryption === 'ssl' ? 'smtps' : 'smtp',
            'auto_tls' => $s->smtp_encryption !== 'none',
            'require_tls' => $s->smtp_encryption === 'tls',
            'username' => $s->smtp_username ?: null,
            'password' => $s->smtp_password ? Crypt::decryptString($s->smtp_password) : null,
            'timeout' => 15,
        ]);

        $mailer->raw($text, function ($message) use ($to, $subject, $s) {
            $message->to($to)->subject($subject)->from($s->mail_from_address, $s->mail_from_name ?: config('app.name'));
        });
    }
}
