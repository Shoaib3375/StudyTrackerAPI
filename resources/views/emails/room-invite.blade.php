<x-mail::message>
# You're Invited to Join {{ $roomName }}!

{{ $ownerName }} has invited you to join their study room.

Use this invite code to join:
<x-mail::panel>
{{ $inviteCode }}
</x-mail::panel>

Or click the button below to join directly:

<x-mail::button :url="$inviteLink">
Join Study Room
</x-mail::button>

This invitation will expire on {{ $expiresAt }}.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
