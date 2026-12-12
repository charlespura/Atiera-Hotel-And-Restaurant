<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Old page addresses (resources/data/legacy-addresses.php) answer with a 308 to the new one, keeping the old ?query
 * appended to the new one, so bookmarks, notification links and forms still work (legacy public/router.php).
 */
final class LegacyAddressController
{
    public function __invoke(Request $request, string $to): RedirectResponse
    {
        $query = (string) $request->getQueryString();
        if ($query !== '') {
            $to .= (str_contains($to, '?') ? '&' : '?').$query;
        }

        return redirect('/'.$to, 308);
    }
}
