<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

Artisan::command('mail:test {email}', function ($email) {
    Mail::raw('This is a test mail from GymXpass.', function ($message) use ($email) {
        $message->to($email)->subject('GymXpass SMTP test');
    });

    $this->info('Mail sent to ' . $email);  
});

//php artisan mail:test yourname@gmail.com