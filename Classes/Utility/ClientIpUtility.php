<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Utility;

use Symfony\Component\HttpFoundation\IpUtils;

class ClientIpUtility
{
    /**
     * Umgebungsvariablen mit vertrauenswürdigen Netzbereichen (CIDR, kommagetrennt).
     */
    private const WHITELIST_ENV_VARS = ['campusRanges', 'sandboxRanges', 'staffRanges'];

    /**
     * Umgebungsvariable mit den Netzbereichen der Mitarbeiterinnen und Mitarbeiter (Teil der Whitelist).
     */
    private const STAFF_ENV_VAR = 'staffRanges';

    public static function resolveClientIp(array $serverParams, string $defaultRemoteAddr = ''): string
    {
        $remoteAddr = (string)($serverParams['REMOTE_ADDR'] ?? $defaultRemoteAddr);
        $forwardedFor = trim((string)($serverParams['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwardedFor === '' || $remoteAddr !== '127.0.0.1') {
            return $remoteAddr;
        }

        $forwardedClientIp = trim(explode(',', $forwardedFor)[0]);
        return filter_var($forwardedClientIp, FILTER_VALIDATE_IP) !== false
            ? $forwardedClientIp
            : $remoteAddr;
    }

    /**
     * Liegt der Client in einem der vertrauenswürdigen Netzbereiche (campusRanges, sandboxRanges, staffRanges)?
     */
    public static function isWhitelisted(array $serverParams): bool
    {
        return self::isInRanges($serverParams, self::getWhitelistedIpRanges());
    }

    /**
     * Liegt der Client im Mitarbeiternetz (staffRanges)?
     */
    public static function isStaff(array $serverParams): bool
    {
        return self::isInRanges($serverParams, self::getIpRanges([self::STAFF_ENV_VAR]));
    }

    /**
     * @param string[] $ranges
     */
    private static function isInRanges(array $serverParams, array $ranges): bool
    {
        if ($ranges === []) {
            return false;
        }

        $clientIp = self::resolveClientIp($serverParams);
        if ($clientIp === '') {
            return false;
        }

        return IpUtils::checkIp($clientIp, $ranges);
    }

    /**
     * Netzbereiche aus den Umgebungsvariablen lesen.
     *
     * @return string[]
     */
    public static function getWhitelistedIpRanges(): array
    {
        return self::getIpRanges(self::WHITELIST_ENV_VARS);
    }

    /**
     * @param string[] $envVars
     * @return string[]
     */
    private static function getIpRanges(array $envVars): array
    {
        $ranges = [];

        foreach ($envVars as $rangeVar) {
            $rawValue = getenv($rangeVar);
            if ($rawValue === false || $rawValue === '') {
                continue;
            }

            foreach (explode(',', $rawValue) as $range) {
                $normalized = trim($range, " \t\n\r\0\x0B\"");
                if ($normalized !== '') {
                    $ranges[] = $normalized;
                }
            }
        }

        return array_values(array_unique($ranges));
    }
}
