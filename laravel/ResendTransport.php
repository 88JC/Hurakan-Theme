<?php

namespace Pterodactyl\Mail;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class ResendTransport extends AbstractTransport
{
    public function __toString(): string
    {
        return 'resend';
    }

    protected function doSend(SentMessage $sent): void
    {
        $key = config('mail.mailers.resend.key');
        if (blank($key)) {
            throw new TransportException('Missing RESEND_API_KEY.');
        }

        $email = $sent->getOriginalMessage();
        if (!$email instanceof Email || count($email->getFrom()) !== 1) {
            throw new TransportException('Resend requires one sender.');
        }

        $payload = [
            'from' => $email->getFrom()[0]->toString(),
            'subject' => $email->getSubject(),
        ];
        foreach (['to' => $email->getTo(), 'cc' => $email->getCc(), 'bcc' => $email->getBcc(), 'reply_to' => $email->getReplyTo()] as $field => $addresses) {
            if ($addresses) {
                $payload[$field] = array_map(fn (Address $address) => $address->toString(), $addresses);
            }
        }
        foreach (['html' => $email->getHtmlBody(), 'text' => $email->getTextBody()] as $field => $body) {
            if ($body !== null) {
                $payload[$field] = is_resource($body) ? stream_get_contents($body) : $body;
            }
        }
        foreach ($email->getAttachments() as $part) {
            $attachment = ['filename' => $part->getFilename(), 'content' => base64_encode($part->getBody())];
            if ($part->hasContentId()) {
                $attachment['content_id'] = $part->getContentId();
            }
            $payload['attachments'][] = $attachment;
        }

        try {
            $response = Http::withToken($key)->acceptJson()->connectTimeout(4)->timeout(12)
                ->withoutRedirecting()->post('https://api.resend.com/emails', $payload);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new TransportException('Could not connect to Resend.');
        }
        if (!$response->successful() || blank($response->json('id'))) {
            throw new TransportException('Resend rejected the message (HTTP ' . $response->status() . ').');
        }
        $sent->setMessageId($response->json('id'));
    }
}
