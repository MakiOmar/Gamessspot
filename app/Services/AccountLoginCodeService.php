<?php

namespace App\Services;

use App\Models\Account;
use App\Models\XboxAccount;

/**
 * Hands out the one-time login codes stored on an account (space- or comma-separated).
 */
class AccountLoginCodeService
{
    /** Order types that deliver a login code to the buyer. */
    public const CODE_TYPES = array('primary', 'secondary', 'full', 'signin', 'home');

    /** Replacement codes an employee may fetch per order. */
    public const MAX_REFETCHES = 3;

    public static function deliversCode(string $type): bool
    {
        return in_array($type, self::CODE_TYPES, true);
    }

    /**
     * Whether an order's sold_item may fetch replacement codes.
     */
    public static function canRefetchForSoldItem(?string $soldItem): bool
    {
        $soldItem = (string) $soldItem;

        return (bool) preg_match('/^ps\d+_(?:primary_stock|secondary_stock|full)$/', $soldItem)
            || (bool) preg_match('/^xbox_(?:signin_stock|home_stock|full)$/', $soldItem);
    }

    /**
     * @return list<string>
     */
    public function parse(?string $raw): array
    {
        $parts = preg_split('/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);

        return array_values($parts ?: array());
    }

    /**
     * Remove and return the first code; null when none are left. Call inside the sale's transaction.
     */
    public function take(Account|XboxAccount $account): ?string
    {
        $codes = $this->parse($account->login_code);
        if ($codes === array()) {
            return null;
        }

        $code = array_shift($codes);
        $account->login_code = implode(' ', $codes);
        $account->save();

        return $code;
    }

    /**
     * Put a code back at the front of the list (e.g. when its sale is undone).
     */
    public function giveBack(Account|XboxAccount $account, string $code): void
    {
        $codes = $this->parse($account->login_code);
        if (in_array($code, $codes, true)) {
            return;
        }

        array_unshift($codes, $code);
        $account->login_code = implode(' ', $codes);
        $account->save();
    }
}
