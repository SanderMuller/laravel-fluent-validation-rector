<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Internal;

use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;

/**
 * Turns a rule-token argument (`'255'`, `'0.01'`) into the literal a typed
 * fluent method receives.
 */
final class ExactNumericLiteral
{
    /**
     * `Int_` or `Float_` for a plain decimal number, `String_` for any other
     * token, and null for a number that doesn't print back as the same token.
     * The fluent rule writes the value back into the rule string, and
     * Laravel shows that string in messages (`:min`), so a rounded or
     * respelled bound (`1.50` → `1.5`) would change the validation result or
     * the message.
     */
    public static function fromToken(string $token): Int_|Float_|String_|null
    {
        if (preg_match('/^-?\d+$/', $token) === 1) {
            $int = (int) $token;

            return (string) $int === $token ? new Int_($int) : null;
        }

        if (preg_match('/^-?\d*\.\d+$/', $token) === 1) {
            $float = (float) $token;

            return (string) $float === $token ? new Float_($float) : null;
        }

        return new String_($token);
    }
}
