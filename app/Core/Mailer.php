<?php
class Mailer 
{
    public static function send(string $to, string $subject, string $body): bool 
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $headers = [
            'From' => MAIL_FROM,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
        ];

        $subject = mb_encode_mimeheader($subject, 'UTF-8');
        return mail($to, $subject, $body, $headers);
    }
}