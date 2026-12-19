# Setting up lesson videos — AMK English Tutoring Platform

Designed & developed by OROGO ADVERTISING.

Lesson videos can come from **Google Drive**, **YouTube**, **Vimeo** or **Bunny Stream**. You can choose a different one for each lesson.

Paste the link in **AMK Learning → Video links** (all lessons on one screen) or on the lesson's own screen. The provider is recognised from the link. The video is only sent to people who are allowed to watch the lesson. Everyone else sees the lock card.

| Provider | Best for | Plays in |
|---|---|---|
| Google Drive | free lessons | the AMK player once a Drive API key is saved (AMK Settings → Video), otherwise Drive's own player |
| YouTube (Unlisted) | free lessons | the AMK player |
| Vimeo | paid lessons on a paid Vimeo plan | the AMK player, always |
| Bunny Stream | paid lessons | Bunny's player, with signed links |

The Google Drive steps (API key, sharing) are on the **AMK Settings → Video** screen.

---

## Vimeo

### 1. Adding a video

Paste any of these:

- `https://vimeo.com/123456789`
- an unlisted link: `https://vimeo.com/123456789/abcdef1234`
- a player link: `https://player.vimeo.com/video/123456789?h=abcdef1234`
- the **whole embed code** from Vimeo (Share → Embed → Copy).

The field shows **Detected: Vimeo** and saves the video number and the private part of unlisted links by itself. Pasting an embed code replaces it with the plain link.

### 2. What students see

Vimeo lessons always play in the **AMK player** (navy and gold). The controls are:

- play / pause
- 10 seconds back and 10 seconds forward
- progress bar with seeking
- current time and total time
- volume and mute
- speed: 0.75×, 1×, 1.25×, 1.5×, 2×
- captions, shown only when the video has them
- full screen

There is no Share, Like, Watch later, picture-in-picture, download, AirPlay or Chromecast button, and no title.

A transparent cover lies over Vimeo's player, so a tap or click goes to the AMK play/pause and never into Vimeo. Links to vimeo.com inside the player are blocked. Keyboards and screen readers use the AMK buttons.

When a student has watched 90% of the video, the **Mark complete** button is highlighted. Logged-in students carry on from where they stopped.

The video number is not in the lesson page. The player asks the website for it, and the website only answers people who may watch the lesson.

If Vimeo refuses to play, students see a clear message. The reason is recorded in **AMK → Troubleshooting**, in the video player list.

### 3. The settings to choose in Vimeo

Open the video in Vimeo and set:

1. **Privacy → Who can watch:**
   - **Embed only** is best for course videos. It plays only where it is embedded, not on vimeo.com. It was called "Hide from Vimeo" before, and it needs a paid plan.
   - **Unlisted** means only people with the link can find it (paid plan).
   - On the **Free** plan the only choice that can be embedded is **Public**.
   - **Private** and **Password** videos cannot play for students.
2. **Privacy → Where can this be embedded?** Choose **Specific domains** and add your website, for example `amkenglishtutoring.co.uk` (Core and higher plans). Otherwise choose **Anywhere**.
3. **Privacy → Downloads:** off.
4. **Appearance → Embed:**
   - switch off the title, the byline (owner's name) and the portrait (owner's picture);
   - switch off the Like, Watch later, Share and Embed buttons;
   - switch off the Vimeo logo if your plan allows it.
5. **Captions:** if you have them, open the video in your Vimeo Library → **Languages** (left of the player) → **+** → upload a WebVTT or SRT file → choose the language and type → Upload, then switch it on. The AMK player then shows its captions button.

### 4. One embed preset for every video

1. Click your profile picture → **Settings** → **Videos** → **Embed presets** → **+ Add new preset**.
2. Name it, for example, "AMK lessons".
3. Switch off the title, byline, portrait, Like, Watch later, Share and Embed, plus the Vimeo logo where allowed.
4. Save. Tick **Also apply to all existing videos** to update the videos you already have.
5. Make it the **default** preset so new uploads get it automatically. To set it on one video instead: open the video → **Appearance** → **Embed** tab → **Embed preset** → "AMK lessons" → Save.

### 5. What works on which Vimeo plan

These are Vimeo's own rules, from Vimeo's help pages (November 2026). They can change, so check Vimeo's plan page before you buy.

| | Free | Creator / Core | Professional / Studio / Enterprise |
|---|---|---|---|
| Hide title, byline, portrait (the AMK player always does this) | ✓ | ✓ | ✓ |
| Vimeo's own controls switched off (`controls=0`) | ✗ | ✓ | ✓ |
| Hide Like / Watch later / Share | ✗ | ✓ | ✓ |
| Hide the Vimeo logo | ✗ | ✗ | ✓ |
| Privacy "Embed only" or "Unlisted" | ✗ (Public only) | ✓ | ✓ |
| Embed on specific domains only | ✗ | Core and higher | ✓ |

**On the Free plan, honestly:**

- The video must be **Public**. Anyone can then find it on vimeo.com, on your Vimeo profile and in Vimeo's "More videos" end screen.
- Vimeo shows its own controls, its Like, Watch later and Share buttons and its logo inside its player. The AMK player crops and covers them so students cannot tap them. While the video loads, or for a moment at the start and end, parts of Vimeo's player can still show.
- Vimeo may ignore the speed setting for free videos. If it does, the speed menu does not appear.

For paid lessons, use a paid plan with **Embed only** and **Specific domains**.

### 6. Vimeo access token and "Check video" (optional)

Vimeo videos play without a token. With a token, **Check video** can also read each video's privacy, download and embed settings.

1. Go to **developer.vimeo.com** → **My apps** → **Create an app**, or open your app.
2. Under **Generate an access token**, choose **Authenticated (you)**, tick **Public** and **Private**, then click **Generate**.
3. Copy the token. Paste it in **AMK Settings → Video → Vimeo access token**, then click **Save Changes**.

Only administrators can see or change the token. The field is masked, and the token is never sent to visitors.

**Check video** (AMK Settings → Video, and the Vimeo status on the Video links screen) warns when:

- downloads are on;
- the video is public, private or has a password;
- embedding is switched off, or your website is not on the "Specific domains" list;
- Vimeo's Like, Watch later or Share buttons, or its logo, are switched on;
- your plan cannot hide Vimeo's controls, buttons or logo.
