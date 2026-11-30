# To do after the National Council session (1 December 2026)

Owner decided to leave these until after the session.

1. **Sign-in: remove leading zeros automatically** (owner, 30 November). A member who types 0100100235 signs in, but then does not see the council poll, is refused at attendance and shows as "not logged in", because those compare the number as text. Small server fix, no app build. On 30 November production had 318 app accounts starting with 0 (105 had used the app, 15 in the last 7 days, 1 a council voter): decide then whether to correct existing ones (each is rewritten when the person signs in again).
2. **Server size** (4 cores): decide after the session.
3. **Store screenshots**: change them with the next app release (iOS needs a new version and build; see `fpm-flutter/BUILD_INFO.md`, "WAITING FOR THE NEXT BUILD").
4. **Push notifications: look at moving from OneSignal to Firebase Cloud Messaging** (owner, 30 November). Look first, decide after; nothing agreed to be changed or built. OneSignal bills (Growth plan, organization "Swift IT Solutions"): $59.08 on 29 October, $139.24 on 29 November (10,020 devices; about $1,670 a year at that level). The jump follows real use: 1,670 active app accounts 29 September to 28 October, 8,150 from 29 October to 28 November (production `user_activity_logs`). Sending through Firebase is free, but it means changing the app and the CMS sending code, a new release on both stores, and keeping both services for members on old versions. Check which OneSignal dashboard features are used.
5. **"Can vote" ticks** (added 30 November): they stay after a meeting and after attendance is deleted in the database. Before the next session run `UPDATE fpm_db.council_roster_members SET can_vote = 0;` (or decide on an automatic reset).
