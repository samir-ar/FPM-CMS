# To do after the National Council session (1 December 2026)

Owner decided to leave these until after the session.

1. **Sign-in: remove leading zeros automatically** (owner, 30 November). A member who types 0100100235 signs in, but then does not see the council poll, is refused at attendance and shows as "not logged in", because those compare the number as text. Small server fix, no app build. On 30 November production had 318 app accounts starting with 0 (105 had used the app, 15 in the last 7 days, 1 a council voter): decide then whether to correct existing ones (each is rewritten when the person signs in again).
2. **Server size** (4 cores): decide after the session.
3. **Store screenshots**: change them with the next app release (iOS needs a new version and build; see `fpm-flutter/BUILD_INFO.md`, "WAITING FOR THE NEXT BUILD").
