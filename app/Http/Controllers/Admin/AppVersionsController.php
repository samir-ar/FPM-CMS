<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Traits\FormTrait;
use App\Http\Traits\FileTrait;
use App\V2\Setting;

class AppVersionsController extends Controller
{
    use FormTrait;
    use FileTrait;


    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id=1)
    {
        $settings = Setting::first();
        return view('components.form')->with([
            'layout'         => 'layouts.cms',
            'pageTitle'		=> 'Edit ',
            'method'		=> 'update',
            'form_action'	=> route('admin.app-versions.update', $id),

            'boxes' => [
                [
                    'wrapper-class' => 'col-md-12',
                    'class' => 'box-default',
                    'box-header' => 'Versions',
                    'form_fields' => [
                        $this->drawHtml('small_text', 'Android Version', 'android_version', $settings->android_version, null, '', 'col-md-6'),
                        $this->drawHtml('small_text', 'IOS Version', 'ios_version', $settings->ios_version, null, '', 'col-md-6'),

                        $this->drawHtml('checkbox', 'Android Force Update', 'force_update_android', $settings->force_update_android, null, '', 'col-md-6'),
                        $this->drawHtml('checkbox', 'IOS Force Update', 'force_update_ios', $settings->force_update_ios, null, '', 'col-md-6'),
                        $this->drawHtml('small_text', 'Internal Election Minimum Build Number (leave blank for no restriction — same number applies to both Android and iOS, since they share one build-number sequence)', 'internal_election_min_build', $settings->internal_election_min_build, null, '', 'col-md-12'),
                        $this->drawHtml('small_text', 'National Council Poll Minimum Build Number (leave blank for no restriction — set only AFTER the new app release is live in both stores, same number for Android and iOS)', 'national_council_min_build', $settings->national_council_min_build, null, '', 'col-md-12'),

                    ]
                    ],[
                       'wrapper-class' => 'col-md-12',
                       'class' => 'box-default',
                       'box-header' => 'Screenshots',
                       'form_fields' =>[
                            $this->drawHtml('checkbox', 'Block screenshots and screen recording in the production app. Ticked = blocked for everyone except the members listed below. Unticked = allowed for everyone. The app reads this when it opens (and after sign-in), only on app version 4.4.33 or newer.', 'block_screenshots', \App\V2\Setting::blockScreenshots(), null, '', 'col-md-12'),
                            $this->screenshotMembersField(),
                        ]
                    ],[

                       'wrapper-class' => 'col-md-12',
                       'class' => 'box-default',
                       'box-header' => 'Message',
                       'form_fields' =>[
                            $this->drawHtml('small_text', 'Update Message Title', 'update_title', $settings->update_title, null, '', 'col-md-12'),
                            $this->drawHtml('small_text', 'Update Message Text', 'update_message', $settings->update_message, null, '', 'col-md-12'),
                        ]
                    ],[
                       'wrapper-class' => 'col-md-12',
                       'class' => 'box-default',
                       'box-header' => 'Landing page (fpmmobile.com) - phone picture',
                       'form_fields' =>[
                            $this->drawHtml('link', 'Current picture', 'current_landing_phone_image', Setting::landingPhoneUrl(), 'View the picture shown now', 'col-md-12'),
                            $this->drawHtml('file', 'New phone picture (PNG / JPG / WEBP, max 5 MB). Leave empty to keep the current one.', 'landing_phone_image', null, 'image/png,image/jpeg,image/webp', '', 'col-md-12'),
                            $this->drawHtml('checkbox', 'Go back to the original built-in picture', 'reset_landing_phone_image', false, null, '', 'col-md-12'),
                        ]
                    ]


            ]
        ]);
    }

    // "Members who may take screenshots": one member number per line, with the name found for each shown below.
    private function screenshotMembersField(): string
    {
        $raw = implode("\n", \App\V2\Setting::screenshotAllowedIds());
        $names = '';
        foreach (\App\V2\Setting::screenshotAllowedIds() as $id) {
            $fpm = \App\V2\FpmUser::whereRaw('TRIM(LEADING \'0\' FROM MemberId) = ?', [$id])->first(['MemberId', 'UserFullName']);
            $names .= '<li>' . e($id) . ' - ' . ($fpm ? e($fpm->UserFullName) : '<span class="text-danger">no member found with this number</span>') . '</li>';
        }

        return "<div class='form-group col-md-12'><label>Members who may take screenshots even while the block is on (one member number per line)</label>"
            . "<textarea class='form-control' rows='6' name='screenshot_allowed_members'>" . e($raw) . "</textarea>"
            . ($names !== '' ? "<ul style='margin-top:8px'>" . $names . "</ul>" : '')
            . "</div>";
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request)
    {
        $this->validate($request, [
            'android_version' => 'required',
            'ios_version' => 'required',
            'update_title' => 'required',
            'update_message' => 'required',
            'landing_phone_image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:5120',
        ]);

        $settings = Setting::first();

        $settings->android_version = request('android_version');
        $settings->ios_version = request('ios_version');
        $settings->update_title = request('update_title');
        $settings->update_message = request('update_message');
        $settings->force_update_android = request('force_update_android')?true:false;

        $settings->force_update_ios = request('force_update_ios')?true:false;

        $settings->internal_election_min_build = request('internal_election_min_build') !== null && request('internal_election_min_build') !== ''
            ? (int) request('internal_election_min_build')
            : null;

        $settings->national_council_min_build = request('national_council_min_build') !== null && request('national_council_min_build') !== ''
            ? (int) request('national_council_min_build')
            : null;

        if (\Illuminate\Support\Facades\Schema::hasColumn('settings', 'block_screenshots')) {
            $settings->block_screenshots = $request->has('block_screenshots') ? true : false;

            $lines = [];
            foreach (preg_split('/[\s,;]+/u', (string) $request->input('screenshot_allowed_members')) ?: [] as $part) {
                $id = \App\Support\MemberId::normalize($part);
                if ($id === '') {
                    continue;
                }
                if (!ctype_digit($id)) {
                    return redirect()->back()->withInput()->withErrors(['screenshot_allowed_members' => "'" . $part . "' is not a member number (digits only)."]);
                }
                $lines[$id] = $id;
            }
            $settings->screenshot_allowed_members = $lines ? implode("\n", $lines) : null;
        }

        if ($request->hasFile('landing_phone_image')) {
            $settings->landing_phone_image = $this->moveFile($request->file('landing_phone_image'), 'landing');
        } elseif ($request->has('reset_landing_phone_image')) {
            $settings->landing_phone_image = null;
        }

        $settings->save();

        return redirect()->back()->with('message', "Updated successfully");
    }
}
