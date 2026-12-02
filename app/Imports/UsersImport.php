<?php

namespace App\Imports;

use App\V2\AppUser;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;

class UsersImport implements ToCollection
{
    public function __construct()
    {
        ini_set('max_execution_time', 2700);
    }

    public function collection(Collection $rows)
    {
        foreach ($rows as $row)
        {
            //Excel structure |Memeber id| Full Name | Phone number

            //if any field is null discard this row
            if($row[0]=="" || $row[1]=="" || $row[2]=="" || $row[0]=="NULL" || $row[1]=="NULL" || $row[2]=="NULL" || !$row[0] ||!$row[1] || !$row[2] ){
                continue;
            }

            //Check if exist: one account per MEMBER (leading zero ignored), whatever phone it was created with
            $key = \App\Support\MemberId::normalize($row[0]);
            if($key === '' || AppUser::whereRaw("TRIM(LEADING '0' FROM member_id) = ?", [ltrim($key, '0')])->count()>0){
                continue;
            }

            // AppUser only lets `verification_nb` be mass-assigned ($fillable), so AppUser::create([...]) silently dropped
            // the member id, name and phone and saved an empty account. Set the fields one by one instead.
            $user = new AppUser();
            $user->member_id = $key;
            $user->name = $row[1];
            $user->phone_number = ltrim((string) $row[2], '+');   // stored without "+", like a sign-in does
            $user->save();

        }
    }


}
