<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class MemberAnnouncementController
{
    public function __invoke(Request $request, Announcement $announcement): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless(Announcement::eligibleBanners($member)->whereKey($announcement->id)->where('banner_dismissible', true)->exists(), 404);

        DB::table('announcement_dismissals')->insertOrIgnore([
            'announcement_id' => $announcement->id, 'user_id' => $member->id,
        ]);

        return back(303);
    }
}
