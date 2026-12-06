<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;

use App\Http\Traits\FormTrait;
use App\Http\Traits\FileTrait;
use App\Http\Traits\BirthdayWishesTrait;

use Carbon\Carbon;
use App\V2\NewsImage;
use App\Events\NewItem;
use App\V2\Group;
use App\Http\Repositories\V2\ApiRepository;
use App\V2\Notification;
use App\V2\NewsAttachement;
use DataTables;
use Storage;

use App\Http\Controllers\Controller;

class NotificationController extends Controller
{
    use FormTrait;
    use FileTrait;
    use BirthdayWishesTrait;


        public function index(Request $request)
        {
            if($request->ajax()) {

                $data = Notification::query();
                return DataTables::of($data)

                    ->addColumn('image', function($row){
                        // many notifications (birthday wishes, ...) have no picture: leave the cell empty, not a broken icon.
                        // Folder is images/notification_images (where store() saves it; the old code looked in "notifications_images").
                        return (string) $row->image === '' ? '' : $this->drawImage('images/notification_images/' . $row->image, '100');
                    })

                    // who received it (owner 2026-12-05): one member (birthday wish, one member id) -> his member id,
                    // phone and photo; many members -> how many.
                    ->addColumn('recipients', function($row){
                        $r = $this->recipientOf($row->id);
                        return $r['count'] === 1 ? '1 member' : number_format($r['count']) . ' members';
                    })
                    ->addColumn('member_id', function($row){
                        $u = $this->recipientOf($row->id)['user'];
                        return $u ? e((string) $u->member_id) : '';
                    })
                    ->addColumn('phone', function($row){
                        $u = $this->recipientOf($row->id)['user'];
                        return $u ? e((string) $u->phone_number) : '';
                    })
                    ->addColumn('member_photo', function($row){
                        $u = $this->recipientOf($row->id)['user'];
                        if (!$u || (!$u->has_upload && (string) $u->member_id === '')) return '';
                        $url = route('admin.bulkpushnotification.memberphoto', $u->id);
                        return "<a target='_blank' href='{$url}'><img loading='lazy' width='60' src='{$url}' onerror=\"this.parentNode.style.display='none'\"></a>";
                    })

                  /*   ->addColumn('action', function($row){
                        return "<a class='edit-link' href='" . route('admin.news.edit', $row->id) . "'>".
                            '<i class="fa fa-edit" aria-hidden="true"></i></a>'.
                            "<a data-toggle='modal' class='delete-link' href='#deleteModal' id='" .route('admin.news.destroy', $row->id) . "'>".
                            "<i class='fa fa-trash' style='color: red;' aria-hidden='true'></i>";
                    }) */

                    ->addColumn('title', function($row){
                        return $row->title;
                    })

                    // when it was sent (owner 2026-12-06); old rows have it too (created_at was always saved)
                    ->editColumn('created_at', function($row){
                        return $row->created_at ? $row->created_at->format('Y-m-d H:i') : '';
                    })

                    ->addColumn('text', function($row){
                        return (strlen($row->text) <= 100)? $row->text : mb_substr($row->text,0,100,'utf-8')."...";
                    })
                    ->rawColumns(['id', 'title','text', 'image', 'member_photo'])
                    ->make(true);
            }


            return view('components.table_ajax')->with([
                'layout'    => 'layouts.cms',
                'pageTitle'	=> 'Push Notification',
                'table_title' => '',
                'slug'		=> 'push-notification',
                'custom_btn' => "<a href='" . route('admin.bulkpushnotification.create') ."' class='btn btn-primary'>Send Notification</a> " .
                    "<a href='" . route('admin.birthdaywishes.send') . "' class='btn btn-default' onclick=\"return confirm('Send birthday wishes to every member whose birthday is today?')\">Send Today's Birthday Wishes</a>",
                'headers'	=> ['id', 'Date', 'Title', "Text", 'Images', 'Sent to', 'Member ID', 'Phone', 'Member photo'],
                'action' => route('admin.bulkpushnotification.index'),
                'columns' => json_encode([
                    ['data' => 'id', 'name' => 'id'],
                    ['data' =>  'created_at', 'name'=> 'created_at'],
                    ['data' =>  'title', 'name'=> 'title'],
                    ['data' =>  'text', 'name'=> 'text'],
                    ['data' =>  'image', 'name'=> 'image'],
                    ['data' =>  'recipients', 'name'=> 'recipients', 'orderable' => false, 'searchable' => false],
                    ['data' =>  'member_id', 'name'=> 'member_id', 'orderable' => false, 'searchable' => false],
                    ['data' =>  'phone', 'name'=> 'phone', 'orderable' => false, 'searchable' => false],
                    ['data' =>  'member_photo', 'name'=> 'member_photo', 'orderable' => false, 'searchable' => false],
                ]),
            ]);
    }


    // Who got notification $id: how many members, and (only when it is exactly one) that member. Looked up once per
    // row of the page (10-100 rows), through the notification_id index of users_notifications.
    private $recipients = [];

    private function recipientOf($id): array
    {
        if (!isset($this->recipients[$id])) {
            $userIds = \DB::table('users_notifications')->where('notification_id', $id)->limit(2)->pluck('user_id');
            $count = $userIds->count() < 2 ? $userIds->count() : \DB::table('users_notifications')->where('notification_id', $id)->count();
            $user = null;
            if ($count === 1) {
                // deleted accounts too (a wished member may have been merged since); never load the photo itself here
                $user = \DB::table('app_users')->where('id', $userIds->first())
                    ->first(['id', 'member_id', 'phone_number', \DB::raw("(custom_image IS NOT NULL AND custom_image <> '') AS has_upload")]);
            }
            $this->recipients[$id] = ['count' => $count, 'user' => $user];
        }

        return $this->recipients[$id];
    }

    // The member's photo for the list: the one he uploaded in the app, else the party photo. Same page permission
    // as the list (page 48), so a list viewer without the "Uploaded photos" page still sees it.
    public function memberPhoto($id)
    {
        $u = \DB::table('app_users')->where('id', $id)
            ->first(['id', 'member_id', \DB::raw("(custom_image IS NOT NULL AND custom_image <> '') AS has_upload")]);
        abort_if(!$u, 404);
        $photos = app(MemberPhotosController::class);
        if ($u->has_upload) {
            return $photos->uploaded($u->id);
        }
        abort_if(!ctype_digit((string) $u->member_id), 404);

        return $photos->party((string) $u->member_id);
    }

    public function create(Request $request){

        $groups = Group::all()->pluck('name', 'group_id')->toArray();

        return view('components.form')->with([
            'layout'         => 'layouts.cms',
            'pageTitle'		=> 'Send Notification',
            'method'		=> 'post',
            'form_action'	=> route('admin.bulkpushnotification.store'),

            'boxes' => [
                [
                    'wrapper-class' => 'col-md-12',
                    'class' => 'box-default',
                    'box-header' => 'Info',
                    'form_fields' => [
                        $this->drawHtml('small_text', 'Title', 'title', $request->old('title') , null, '', 'col-md-12 required'),
                        $this->drawHtml('small_text', 'Text', 'text', $request->old('text') , null, '', 'col-md-12 required'),

                        //$this->drawHtml("select-box","Type","type",null,["Memo","News","Event","Poll"],"", 'col-md-12 required'),
                        $this->drawHtml('image', 'Image', 'image', null, null, '', 'col-md-12'),

                        //$this->drawHtml('multiple-file-upload', 'UploadImage', 'image', null, ['add' => route('admin.notificationimage.upload'), 'delete' => route('admin.notificationimage.delete'), 'default' => null] , '', 'col-md-12'),

                        $this->drawHtml('multiple-select-box', 'Groups (leave empty to send to all members)', 'groups[]', $request->old('groups'), $groups, '', 'col-md-12'),
                        $this->drawHtml('small_text', 'Member IDs (optional, comma-separated — if filled, sends only to these members and skips Groups entirely)', 'member_ids', $request->old('member_ids'), null, '', 'col-md-12'),
                    ],
                ]

            ]
        ]);
    }


    public function sendBirthdayWishes(Request $request){
        $count = $this->sendTodaysBirthdayWishes();

        return back()->with('message', "Sent birthday wishes to {$count} member(s).");
    }


    public function deleteImage(Request $request){
        $name = request('name');
        $this->removeFile('images/notification_images'.$name);
        return $name;
    }


    public function imageUpload(Request $request){
        $this->validate($request, [
            'myfile' => 'required|max:700',
        ]);

        $image = $request->file('myfile');
        return $this->moveFile($image, 'images/notification_images');
    }


    public function store(Request $request){
        $this->validate($request, [
            'title' => 'required',
            'text' => 'required',
            'image' => 'mimes:jpeg,png,jpg,gif,svg|max:4000',
        ]);

        $image = null;

        if(request("image")){
           $image =  $this->moveFile(request('image'), 'images/notification_images');
        }


        // The picture's web address. moveFile() returns only the file NAME; the file sits in images/notification_images.
        // (Until 2026-12-05 the folder was missing from the address: it pointed nowhere, S3 answered 403, and no phone
        // ever showed a picture sent from this form.)
        $imageUrl = $image ? $this->storageUrl('images/notification_images/' . $image) : null;

        //push notification
        $request->request->add([
            'title' => request('title'),
            'title_ar' => request('title'),
            'text' => request('text'),
            'text_ar' => request('text'),
            'image' => $imageUrl,
            'image_path' => $imageUrl,
            // file name only, saved on the notification row for the list's Images column
            'notification_image' => $image,
        ]);


        //If specific member IDs were entered, they take priority and skip the
        //Groups path entirely (the external TWH groups-members API has been
        //observed to intermittently return empty for large group counts).
        if (request('member_ids')) {
            $memberIds = array_values(array_filter(array_map('trim', explode(',', request('member_ids')))));
            $request->merge(['member_ids' => $memberIds, 'groups' => []]);
        } else {
            //If specific groups were selected, send only to them; otherwise default to all members
            if (request('groups')) {
                $groups = request('groups');
            } else {
                $groups = Group::all()->pluck('group_id')->toArray();
            }
            $request->merge(['groups' => $groups, 'member_ids' => []]);
        }

        //add the news to the request for the event
        //$request->request->add(['news' => $news->id]);

        event(new NewItem($request));

        return redirect()->route('admin.bulkpushnotification.index')->with('message', 'All the users have been notified.');
    }
}
