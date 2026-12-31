<?php

declare(strict_types=1);

namespace JsonSchema\Tool\Validator;

/**
 * Validates an e-mail address as the Mailbox of RFC 5321, section 4.1.2.
 */
class EmailValidator
{
    public static function isValid(string $email): bool
    {
        // A path is limited to 256 octets including the angle brackets, RFC 5321, section 4.5.3.1.3
        if (strlen($email) > 254) {
            return false;
        }

        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }

        $localPart = substr($email, 0, $at);
        $domain = substr($email, $at + 1);

        return self::isValidLocalPart($localPart) && (self::isValidDomain($domain) || self::isValidAddressLiteral($domain));
    }

    private static function isValidLocalPart(string $localPart): bool
    {
        $atext = '[A-Za-z0-9!#$%&\'*+\-\/=?^_`{|}~]';
        $dotString = $atext . '++(?:\.' . $atext . '++)*+';
        // qtextSMTP and quoted-pairSMTP, both limited to printable US-ASCII
        $quotedString = '"(?:[\x20\x21\x23-\x5B\x5D-\x7E]|\\\\[\x20-\x7E])*+"';

        return strlen($localPart) <= 64 && preg_match('/^(?:' . $dotString . '|' . $quotedString . ')\z/', $localPart) === 1;
    }

    private static function isValidDomain(string $domain): bool
    {
        $label = '[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?';

        return preg_match('/^' . $label . '(?:\.' . $label . ')*\z/', $domain) === 1;
    }

    /**
     * Validates an IPv4 or IPv6 address literal of RFC 5321, section 4.1.3.
     */
    private static function isValidAddressLiteral(string $domain): bool
    {
        if (preg_match('/^\[(?:(?<ipv4>[0-9.]++)|IPv6:(?<ipv6>[0-9A-Fa-f:.]++))]\z/i', $domain, $matches) !== 1) {
            return false;
        }

        if (isset($matches['ipv6']) && $matches['ipv6'] !== '') {
            return self::isValidIpv6($matches['ipv6']);
        }

        return self::isValidIpv4($matches['ipv4']);
    }

    private static function isValidIpv4(string $address): bool
    {
        // Snum is one to three digits, leading zeros are allowed
        if (preg_match('/^([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})\z/', $address, $matches) !== 1) {
            return false;
        }

        foreach (array_slice($matches, 1) as $snum) {
            if ((int) $snum > 255) {
                return false;
            }
        }

        return true;
    }

    private static function isValidIpv6(string $address): bool
    {
        $maxGroups = 8;

        $lastColon = strrpos($address, ':');
        if ($lastColon === false) {
            return false;
        }

        // IPv6v4-full and IPv6v4-comp end with an IPv4 address that takes the place of two groups
        $ipv4 = substr($address, $lastColon + 1);
        if (strpos($ipv4, '.') !== false) {
            if (!self::isValidIpv4($ipv4)) {
                return false;
            }

            $address = substr($address, 0, $lastColon + 1);
            if (substr($address, -2) !== '::') {
                $address = substr($address, 0, -1);
            }
            $maxGroups = 6;
        }

        $parts = explode('::', $address);
        if (count($parts) > 2) {
            return false;
        }

        $groupCounts = array_map([self::class, 'countIpv6Groups'], $parts);
        if (in_array(null, $groupCounts, true)) {
            return false;
        }

        // IPv6-full has all groups, in IPv6-comp the "::" stands for at least two of them
        return count($parts) === 1 ? $groupCounts[0] === $maxGroups : array_sum($groupCounts) <= $maxGroups - 2;
    }

    private static function countIpv6Groups(string $groups): ?int
    {
        if ($groups === '') {
            return 0;
        }

        if (preg_match('/^[0-9A-Fa-f]{1,4}(?::[0-9A-Fa-f]{1,4})*+\z/', $groups) !== 1) {
            return null;
        }

        return substr_count($groups, ':') + 1;
    }
}
