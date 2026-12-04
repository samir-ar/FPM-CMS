<?php

namespace App\Mail;

use App\V2\AcademyCourse;
use App\V2\AcademyRegistration;
use Illuminate\Mail\Mailable;

// "New registration to an FPM Academy course", with the person's details and answers.
class AcademyRegistrationReceived extends Mailable
{
    public AcademyRegistration $registration;
    public ?AcademyCourse $course;
    public string $link;
    public bool $isTest;

    public function __construct(AcademyRegistration $registration, ?AcademyCourse $course, bool $isTest = false)
    {
        $this->registration = $registration;
        $this->course = $course;
        $this->isTest = $isTest;
        $this->link = route('admin.academy-registrations.index', $registration->course_id);
    }

    public function build()
    {
        return $this
            ->subject(($this->isTest ? '[TEST] ' : '') . 'FPM Academy: new registration - ' . ($this->course ? $this->course->title : 'course ' . $this->registration->course_id))
            ->view('emails.academy_registration');
    }
}
