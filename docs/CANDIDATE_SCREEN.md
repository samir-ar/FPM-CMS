# Candidates screen: how a candidate's page is filled

Address: `/admin/national-council-poll/{poll}/candidates-screen` (production poll 2, staging poll 1). Each candidate has one text field (poll → "Candidate pages") plus a place on the screen.

## Text

Format in `app/Support/CandidatePageText.php`: `## Tab | Title | Small line above` starts a page; `- ` bullets; `2009 - 2018 | what` timeline rows; `### Box title` boxes (`### 1. title` numbered); anything else is a paragraph. On a page the order shown is bullets, paragraphs, timeline, boxes.

**Never shorten a candidate's text** without the owner's word.

## Pictures (a candidate's own slides), since 1 December 2026

```
## 1
image: slide1.png

## 2
image: slide2.png
```

- A page with an `image:` line shows only the picture. Plain file names only (`png`, `jpg`).
- The files are at `storage/app/council_candidate_slides/{poll}/{member}/` **on each server**. They are not in git, so a git comparison of servers does not cover them, and a new server or database needs them copied.
- Served by `CouncilCandidateScreenController@slide`, to the same CMS users as the screen. Owner of the files: `www-data`.
- Typing new text in the CMS removes the `image:` lines; the files stay on the server.

## Making the pictures from a PowerPoint

1. Work on a copy. Export each slide to PNG, 1920 wide, with PowerPoint (`Slide.Export`), file opened read only with macros disabled. Animations disappear; speaker notes are not exported. **Never publish speaker notes.**
2. Large flat pictures: save as JPG (quality 90).
3. Screen colours (only when the slides are shapes and text): in the copy's slide XML change the colours to orange `F48D24`, gold `FFC88A`, text `F7F5F0`, muted `B3C9D9`; export once on a white and once on a black background and combine the two into see-through PNGs (`alpha = 1 - (white - black)/255`).
4. Look at every slide before it goes on a server (right-to-left titles are the usual problem).

## Putting it on production

Staging first. Production package: changed code (if any) + the picture files under `storage/app/council_candidate_slides/2/...` + a data script that checks the current text of each candidate before replacing it, saves a backup in `/root`, and sets `screen_order`. See the entry of 1 December 2026 in `OPERATIONAL_NOTES.md`.

## Order

`council_candidate_pages.screen_order` is the order on this screen only; the voting order in the app is separate. The screen reads right to left: first candidate top right.
