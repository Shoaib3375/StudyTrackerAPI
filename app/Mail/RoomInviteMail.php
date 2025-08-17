<?php

namespace App\Mail;

use App\Models\StudyRoom;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RoomInviteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public StudyRoom $room,
        public string $inviteeEmail
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're invited to join {$this->room->name} study room!",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.room-invite',
            with: [
                'roomName' => $this->room->name,
                'inviteCode' => $this->room->invite_code,
                'inviteLink' => $this->room->invite_link,
                'ownerName' => $this->room->owner->name,
                'expiresAt' => $this->room->invite_link_expires_at->format('M j, Y H:i')
            ],
        );
    }
}
