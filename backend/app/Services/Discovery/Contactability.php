<?php

namespace App\Services\Discovery;

use Illuminate\Support\Facades\DB;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;
use libphonenumber\PhoneNumberType;

final class Contactability
{
    public const VERSION = 'contact-v2-mobile';

    public function validPhone(string $value): bool
    {
        try {
            $util = PhoneNumberUtil::getInstance();
            return $util->isValidNumberForRegion($util->parse($value, 'IN'), 'IN');
        } catch (NumberParseException $e) {
            return false;
        }
    }

    public function validMobile(string $value): bool
    {
        try {
            $util = PhoneNumberUtil::getInstance();
            $number = $util->parse($value, 'IN');
            return $util->isValidNumberForRegion($number, 'IN')
                && $util->getNumberType($number) === PhoneNumberType::MOBILE;
        } catch (NumberParseException $e) {
            return false;
        }
    }

    public function verifiedContacts(int $workspace, int $businessId, ?string $channel = null): array
    {
        $query = DB::table('contacts')->where('workspace_id', $workspace)->where('business_id', $businessId)
            ->where('verified', true)->where('verified_at', '>=', now('UTC')->subDays(180))
            ->whereIn('channel', ['email', 'phone'])
            ->whereIn('verification_method', ['website', 'phone-call', 'email-response'])
            ->where(function ($q) { $q->whereNotNull('source_id')->orWhereIn('verification_method', ['phone-call', 'email-response']); })
            ->where(function ($q) { $q->whereNull('retention_expires_at')->orWhere('retention_expires_at', '>', now('UTC')); });
        $query->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('sources as expired_source')->whereColumn('expired_source.id', 'contacts.source_id')
                ->where('expired_source.retention_expires_at', '<=', now('UTC'));
        });
        if ($channel) $query->where('channel', $channel);
        $blocked = DB::table('suppression_records')->where('workspace_id', $workspace)->where('business_id', $businessId)->exists();
        if ($blocked) return [];
        return $query->get()->filter(function ($contact) use ($workspace) {
            if ($contact->channel === 'phone' && ! $this->validMobile($contact->value)) return false;
            if ($contact->channel === 'email' && ! filter_var($contact->value, FILTER_VALIDATE_EMAIL)) return false;
            $suppressionChannel = $contact->channel === 'email' ? 'email' : 'whatsapp';
            return ! DB::table('suppression_records')->where('workspace_id', $workspace)
                ->where('channel', $suppressionChannel)
                ->where('normalized_value', mb_strtolower(trim($contact->value)))->exists();
        })->values()->all();
    }

    public function score(int $workspace, int $businessId): array
    {
        $mobileContacts = $this->verifiedContacts($workspace, $businessId, 'phone');
        $contacts = $mobileContacts ? $this->verifiedContacts($workspace, $businessId) : [];
        $channels = [];
        $score = 0;
        foreach ($contacts as $contact) {
            $method = $contact->verification_method;
            $points = match ($method) {
                'email-response' => 80,
                'phone-call' => 75,
                default => $contact->channel === 'email' ? 45 : 40,
            };
            $score = max($score, $points);
            $channels[$contact->channel] = true;
        }
        if (count($channels) > 1) $score = min(100, $score + 15);
        return ['score' => $score, 'verified_channels' => array_keys($channels), 'rule_version' => self::VERSION];
    }
}
