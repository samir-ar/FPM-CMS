<?php

namespace App\Mail;

use App\V2\MembershipApplication;
use Illuminate\Mail\Mailable;

// "A new membership application was sent from the app": all the answers in the e-mail (the form has no documents or photos)
// plus the link to the CMS page (which needs a login and the right permission).
class MembershipApplicationReceived extends Mailable
{
    public MembershipApplication $application;
    public string $link;
    public bool $isTest;

    public function __construct(MembershipApplication $application, bool $isTest = false)
    {
        $this->application = $application;
        $this->isTest = $isTest;
        $this->link = $isTest ? route('admin.membership-applications.index') : route('admin.membership-applications.show', $application->id);
    }

    public function build()
    {
        return $this
            ->subject(($this->isTest ? '[TEST] ' : '') . 'FPM membership application: ' . $this->application->fullName())
            ->view('emails.membership_application');
    }
}
