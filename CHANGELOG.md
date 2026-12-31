# Changelog
All notable changes to this project will be documented in this file.

# v1.25.5 — 2026-12-30
- **AI image review moves to a model that is not being shut down.** OpenAI removes `gpt-4.1-mini` on 14 January 2027; after that, every OpenAI image review would fail. The default is now `gpt-5.4-mini`, and the upgrade moves a site still on `gpt-4.1-mini`. Any other model an administrator chose is kept.
  - OpenAI's suggested replacement, `gpt-6-luna`, was not used: on made-up test images it scored a second person at the desk as no evidence, where `gpt-4.1-mini` and `gpt-5.4-mini` both escalated it.
  - `gpt-5.4-mini` gives ordinary webcam views lower scores than `gpt-4.1-mini` did, so expect fewer "Inconclusive" results on them. The verdict still only adds to a hold; it never releases one.
  - Newer models can use the reply's length limit for reasoning and return a cut-off verdict. The request now turns reasoning off for them.

# v1.25.4 — 2026-12-01
- **A student who is turned away sees that first (CPIT-538, Student Affairs).** On an exam that does not allow the student's browser, or that needs a computer when they are on a phone or tablet, the quiz page still opened with the bold line "To continue with this quiz attempt you must open your webcam…", and the reason they could not start was in plain text further down. The webcam line is now left out for a student who cannot start, and the message saying which browser or device to use is the bold line. Students who can start see the page as before.
  - The Moodle app still receives the message as plain text, and it too is no longer sent the webcam line for a student who is turned away.
- **Browser wording from Student Affairs, and Opera is allowed (CPIT-538).**
  - The "Browsers:" note on the quiz page and the device-readiness page now reads "use Chrome or Edge on a Windows or Mac computer for full monitoring. Phones and tablets are not permitted with ACE and Degree program proctored exams." The sentences saying Firefox works and Safari works are gone, and phones and tablets are "not permitted with ACE and Degree program" exams where the note said "not recommended". Where an exam turns browsers away, the note keeps one sentence between those two naming the browsers that cannot start it (Safari; or Firefox and Safari).
  - Opera may start an exam wherever Chrome may. It is built on Chrome and supports the same checks, but names itself, so it was turned away as "a browser this exam does not support" under both restricted choices. The choices of "Browsers allowed to start an exam" are now *Chrome, Edge, Opera or Firefox (not Safari)* and *Chrome, Edge or Opera only*, and a student who is turned away is told "This exam must be taken in Google Chrome, Microsoft Edge or Opera" (or "…, Opera or Mozilla Firefox"). Opera Mini is still turned away.
  - No setting changes: a site or profile keeps the choice it has. An exam that should turn Firefox away needs *Chrome, Edge or Opera only*.

# v1.25.3 — 2026-11-30
- **A held attempt's marks no longer show on the student's quiz page (CPIT-541, Student Affairs).** A hold emptied the gradebook grade and the quiz's "Highest grade", but the "Your attempts" list on the quiz page still printed each attempt's Points and Grade, so a student told their grade was withheld could read "9.00 out of 10.00" just below. While a student has an active hold on a quiz, each attempt in that list now shows its status, start and finish times and duration, and one row reading "Grade: Withheld while your attempt is under proctoring review". Points, grade, any extra grade items and the overall feedback are left out, for every attempt on that quiz, since any of them would give the withheld result away. They return when the hold is released.
  - When a reviewer confirms the violation, or the attempt was failed automatically, that attempt scores zero. Its own entry in the list then reads "Grade: Zero: a proctoring violation was recorded for this attempt" instead of the marks it would have had; the student's other attempts show their marks as usual.
  - The marks stay on the attempt, so staff reports, the Results report and the grade restored on release are unchanged. Staff looking at their own quiz page are not affected.
  - The marks are removed from the page on the server before it is sent, not hidden in the browser.
  - This covers the quiz page. The attempt review page and the Moodle mobile app read marks their own way and are not changed; exams that withhold grades should keep attempt review off, as Saylor's do.

# v1.25.2 — 2026-11-25
- **The browser notice before an exam follows the browsers the exam allows (CPIT-538).** The quiz page and the device-readiness page always said "Safari works but has had less testing", even where "Browsers allowed to start an exam" (site setting or proctoring profile, since v1.20.0) turns Safari away. The notice now reads the quiz's setting:
  - *Any browser*: the wording is unchanged.
  - *Chrome, Edge or Firefox (not Safari)*: Chrome or Edge for full monitoring, Firefox without the second-monitor check, and Safari, or any browser on an iPhone or iPad, cannot start the exam.
  - *Chrome or Edge only*: Chrome or Edge on a Windows or Mac computer; other browsers, Firefox and Safari included, cannot start the exam.

  A quiz on a proctoring profile gets its profile's notice. Each wording is a language string (`supportedbrowsers`, `supportedbrowsers_nosafari`, `supportedbrowsers_chromeedge`), so Student Affairs can still adjust it without a release. Which browsers are allowed is unchanged: the site default is still *Any browser*, so Safari stays allowed on a site until that setting or a profile says otherwise.

# v1.25.1 — 2026-11-24
- **The quiz setting that turns proctoring on is now "Enable proctoring", with Yes or No.** In a quiz's settings, under Proctoring, the setting was labelled "Webcam identity validation" and its choices were "Not required" and "Enable webcam capture by Proctoring". The setting turns on all of a quiz's proctoring, not only the webcam, so the label and choices now say so. Wording only: the stored value and every quiz's current choice are unchanged.

# v1.25.0 — 2026-11-17
- **Messages to students can be worded per proctoring profile (Student Affairs).** Once the site has proctoring profiles, the "Messages to students" page has a tab for the site's wording ("All exams") and one for each profile. On a profile's tab, a message can be given wording of its own, which the students of exams on that profile receive: an ACE credit exam can say something a certificate exam does not. A message with no wording of its own on a profile uses the site's wording, as before, and "Use the site wording" goes back to it. The editor, its placeholders and its preview work as they do for the site's wording.
  - This covers the messages about an exam: grade held, hold released, violation confirmed, failed automatically (both kinds), and the two photo ID exception emails. The three reference photo messages are about the student rather than one exam, so they keep one wording for everyone; a profile's tab lists them and says so.
  - Which wording is sent follows the profile the quiz has when the message is sent.
  - Resetting the site's wording leaves each profile's own in place. Deleting a profile deletes its wording.
  - Upgrade: the stored wording gains a profile column (`quizaccess_proctoring_msg_texts.profileid`, 0 for the site's wording), and is unique per string and profile instead of per string. Existing wording is kept as the site's.

# v1.24.0 — 2026-11-17
- **Flag rules: what lists an attempt as "Flagged" can be set (Student Affairs).** An attempt with no grade hold was listed as Flagged as soon as one event of any kind was recorded, so a single tab switch sat in the same list as a face mismatch. A new page, Saylor Proctored Quiz > Flag rules, has a setting "What flags an attempt": *Any detected event* (the default, so nothing changes on upgrade) or *The flag rules below*. On the rules, an attempt is flagged only when a risk factor reaches its count, or its risk score reaches the flag score. The page ships with the counts Student Affairs proposed: face mismatch, phone visible in webcam, possible AI tool, desktop captures at a possible AI tool, no webcam capture and faster than the minimum pace at 1; screen share stopped or wrong monitor at 2; no face visible at 3; tab switching or focus loss at 5; and a risk score of 60. "Signs of software operating the exam page" (new in v1.23.0, after that list) also starts at 1. The other factors start at 0, which means they never flag by themselves.
  - A proctoring profile can change the setting, every count and the flag score for its quizzes (new *Flag rules* section on the profile's edit page), so ACE and degree exams can be flagged on less than certificate exams.
  - A flagged row on the Attempts report names the rules it met ("Flagged for: No face visible (3)"), and the CSV export's Status column carries the same text.
  - The rules use the counts the risk score uses. A factor that is switched off on the Risk factor scoring page, or in the quiz's profile, is not counted and cannot flag; neither can a factor a reviewer marked as a false positive.
  - Only the Flagged list changes. Holds, grades and certificates still follow the high-risk threshold, and an attempt with a hold keeps the state its hold gives it.
  - An attempt a reviewer signed off stays Reviewed, with their name on it, when the rules no longer list it.
  - On the rules, the Attempts report scores every unheld attempt in the selected period to judge it, as the risk filters already do; with the setting on *Any detected event* and no profile on rules, the report runs exactly as before.
- **The Attempts report can be filtered by proctoring profile (Student Affairs).** A new "Proctoring profile" filter on Proctoring reviews > Attempts lists only the attempts on quizzes that use one profile (for example ACE credit), or only those on no profile; the counts above the list, the paging and the CSV export follow it. Each row names its quiz's profile under the exam name, and the CSV has a "Proctoring profile" column. The filter appears once the site has at least one profile. A quiz is listed under the profile it has now, so attempts taken before the quiz was given a profile move with it.
- **Staff with the proctoring settings permission can manage proctoring profiles.** The Proctoring profiles page was open to site administrators only. Staff holding "Manage the site-wide proctoring settings" (`quizaccess/proctoring:manageadminsettings`) can now add, edit and delete profiles too, from a new "Proctoring profiles" tab beside Settings, Risk factor scoring and Flag rules on their settings page (`/mod/quiz/accessrule/proctoring/adminsettings.php`). A profile changes only settings those tabs already let them change for the whole site, so this opens nothing new; credential fields and the AI review settings stay site-administrator only, and a test now holds profiles to that.
- **No more "Identifier 'isCameraAllowed' has already been declared" in the browser console.** Staff saw this error on Learn pages that had nothing to do with an exam, such as a course syllabus, with the console pointing at Moodle's own files. The proctoring script declared two variables outside its module. Moodle serves every plugin's scripts as one file and sends that whole file again when a page asks for a single script by address; the second copy then declared the variables again, which the browser rejects, discarding that copy. The first copy had already loaded in full, so the camera, photo ID and screen-share steps were not affected. The variables are now inside the module, and a test loads every script of the plugin twice to keep it that way.

# v1.23.0 — 2026-11-11
- **Signs that software, not the student, is operating the exam page.** An AI browser or agent can read a quiz and answer it by driving the page. The exam page now watches for the traces that leaves and logs each as a "Sign of software operating the exam page" event, which says which sign was seen:
  - a click or key press on the answer form that a script generated, rather than a mouse, keyboard or touch screen;
  - an answer that changed with no key press, click or touch just before it (choice buttons, checkboxes and typed text; a dropdown only when the last press was not on it, since choosing from its list can take any length of time);
  - a mouse pointer that jumped from one click to a far-away next click without moving across the page;
  - a browser that reports it is controlled by automation software;
  - use of a hidden control beside the answer form that people cannot see, tab to or hear in a screen reader, and that only software reading the page can find.
- **New risk factor: "Signs of software operating the exam page"** (AI tools & copying group; 15 points per event, 45 at most, adjustable per site and per proctoring profile). Each kind of sign is logged at most once per quiz page. Voice control, switch access and remote-desktop tools can leave the same signs, so the factor is review-only: it can hold an attempt for a reviewer but never fails one automatically. When desktop capture is on, the event carries a capture of the screen at that moment.
- It runs as part of "Monitor browser activity", with no new setting; with that off, reports list the factor as not monitored. Only which kind of sign was seen is stored, never what the student typed or chose, and the student privacy notice's browser-activity line now says so.
- This raises the cost of using an agent and gives reviewers something to act on; it does not make one impossible. An agent that moves the pointer like a hand, or works from another device, leaves none of these signs. A lockdown browser such as Safe Exam Browser is the control that keeps in-browser agents out.

# v1.22.3 — 2026-11-10
- **The webcam sees the whole width of a computer's camera (CPIT-510, Student Affairs).** During the pre-check face photo and the exam, the plugin asked every camera for a portrait picture (960x1280). A laptop or desktop webcam is landscape, so the browser cut the picture down to its middle and dropped the left and right of the view, about half of it on a 16:9 camera. Computers are now asked for a landscape picture (1280x720), so the saved photos, the face checks and phone detection all get the camera's full width; phones and tablets still use portrait. The round preview on the exam page shows the middle of that picture, and the saved photos in the reports show all of it.
- **"Width of the webcam image" says what it does.** The setting is the width each webcam photo is saved at; it never changed how much the camera sees or the size of the preview, which is why changing it showed no difference on the exam page. It is renamed "Width of each saved webcam photo (pixels)" and its description says so. A landscape photo is saved at least 480 pixels wide (a portrait one at least 240, as before), so a low setting such as the default 230 no longer produces a strip too short to check a face in.

# v1.22.2 — 2026-11-10
- **A "Single-monitor check" override now applies during the exam, not only at the pre-check (CPIT-480, Student Affairs).** With the override set to Disabled, the pre-check let the student through, but the attempt page still used the site (or profile) setting, so a second monitor was still warned about, blurred and logged against the student in Chrome and Edge. The attempt page now reads the student's override on each page load: Disabled switches off the detection and the blur, and the report lists extra monitors as not monitored for that attempt; Enabled turns the check on (as Block) where the site has it off.

# v1.22.1 — 2026-11-10
- **Risk level labels can be edited again on the Risk factor scoring page.** Typing a new "starts at" value for High or Critical was corrected on every keystroke: with Moderate at 40, the first digit of "70" was replaced by 40 and the next digit made it 400, which became 100 and pushed Critical to 100 with it. The colour bar and ranges still follow as you type, but the fields are only put back in order (High not below Moderate, Critical not below High) when you leave the field or press Enter.

# v1.22.0 — 2026-11-06
- **Proctoring profiles can score risk their own way.** A profile's edit page has two new sections, *Risk factor scoring* and *Risk levels*. For each risk factor a profile can switch it on or off and set its points per event and its maximum; it can also set where Moderate, High and Critical start. So a Certificate profile can score the same evidence more lightly than a Degree or ACE credit profile, on top of the high-risk threshold and action profiles could already set. Blank fields follow the site's Risk factor scoring page, whose value each field shows. The score cap stays site-wide, so every report keeps one scale.
  - Scores, levels, the attempt report's risk meter and "not monitored" list, hold decisions after submission and after an event AI review, and the Attempts report's band filter all use the attempt's own quiz's profile.
  - Site-wide questions take the profiles into account: the highest reachable score (report filters and the auto-release ceiling) is the highest of the site's and every profile's, and a review-only factor switched on in any profile keeps the review queue reachable.
  - When a profile moves the risk levels, the band filter stops printing the site's score ranges, and the review backlog bands each hold by its own quiz's levels.
  - The profile form refuses levels that would fall (for example Critical below High), counting the site's value for any level left blank.

# v1.21.0 — 2026-10-30
- **Proctoring profiles: different rules for different kinds of exam.** Site administrators define named profiles under Saylor Proctored Quiz > Proctoring profiles, and each proctored quiz picks one in its settings ("Proctoring profile"). A profile replaces only the site settings it names, so an "ACE credit" profile can require photo ID verification, block phones and tablets (desktop or laptop only), hold attempts at a lower risk score and end an attempt after fewer face strikes, while a "Certificate" profile requires only the webcam with a lighter threshold. Settings resolve site → profile → the quiz's own setting → per-student override; a quiz's "Use the profile or site default" choices follow its profile. Profiles can change: webcam face check, ID verification, entire-screen share, phone/tablet behaviour, CAPTCHA, multiple-monitor detection, phone detection, face strikes, the high-risk action and the high-risk threshold. Deleting a profile returns its quizzes to the site settings. Quizzes without a profile behave exactly as before.
  - ID verification can now differ per quiz (through its profile); it was a site-only setting.
  - The review queue's "can a hold still be opened" check counts quizzes that take a hold from their profile.
- **Browsers allowed to start an exam.** A new setting, "Browsers allowed to start an exam" — any browser, Chrome/Edge/Firefox (not Safari), or Chrome or Edge only — which a proctoring profile can set per kind of exam (for example Chrome or Edge only for ACE credit). A student on another browser sees, on the quiz page and instead of the start button, which browsers to use and which one they are on; the precheck refuses a new attempt from it too. Every browser on an iPhone or iPad counts as Safari, since it runs Safari's engine; Brave and Vivaldi count as Chrome. The browser is read from its user agent, which a student can change, so this guides honest students rather than proving the browser. The site default is any browser, so nothing changes until it or a profile is set.

# v1.20.0 — 2026-10-29
- **The on-page calculator is now a scientific calculator** (exams that allow a calculator, CPIT-482). It adds sin, cos and tan and their inverses, ln, log, √, x², xʸ, x!, %, π, e and Ans (the previous answer), with a Deg/Rad switch that starts in degrees. In degrees, sin(180) and cos(90) are exactly 0. It still never runs what the student types as code. Keys whose label isn't clear have spoken names for screen readers. Typing works like the keypad: after a result, a typed number starts a new calculation and a typed operator carries on from the answer. On a short screen, such as a phone held sideways, the taller panel scrolls inside itself instead of running off the top.

# v1.19.0 — 2026-10-28
- **Bulk decisions, exports and two filters on the Proctoring reviews pages (CPIT-515, Student Affairs).**
  - **Bulk Release / Confirm** on the Attempts report: a checkbox on every row with an active hold the reviewer may decide, a select-all for the page, and "Release selected — no concern" / "Confirm violation for selected" above the table. Each asks first, naming how many attempts it will decide. Every selected hold is checked as a single decision is — still active, and reviewable by this reviewer on that quiz — and one that fails the check is skipped and counted in the result, never decided.
  - **Export to CSV** on the Attempts report: every row the current filters and queue select, not just the visible page — risk score and level, student, email, Moodle ID, status, who decided it, course, quiz, started, grade with its maximum in a column of its own, duration, account age at attempt, detected events and signals.
  - **Download all ID exception requests** from the ID exceptions page, decided and pending: each request with the student's reason and explanation, and its outcome — approved, declined, replaced by a later request, or pending — with when and by whom it was decided (`id_exception::history()`). The queue only ever showed pending requests, so there was no record of past ones.
  - **"Passing grades only"** on the Attempts report's filters: attempts whose own grade reached the quiz's pass grade in the gradebook. An ungraded attempt, or one on a quiz with no pass grade, is left out.
  - **"Certificate" filter** on Held certificates: all held attempts, only those a certificate hangs on, or only those with no certificate at stake. The CSV download and decisions keep the filter.

# v1.18.1 — 2026-10-28
- **Proctoring dates read as Moodle's own dates do (CPIT-512, Student Affairs).** Every staff-facing proctoring date — reports, queues, the message editor, the "My proctoring photo" page — was printed in one fixed institution timezone with the zone named, so a reviewer whose Moodle time was Central saw one time on an attempt's results page and another on its proctoring report, and could not change it: the Saylor profile form has no timezone field. `display_time` now formats in the reader's timezone (their profile's, or the site default), in core's quiz-report format, without a zone label — exactly as the rest of the site shows dates. The ID exception emails keep their named Eastern time, since an email is read away from the site.
- **The message editor's sample exam name is a real one (CPIT-512).** The [quiz] sample was "Final Exam", which made it look as if messages would name a generic exam; it is now "BUS101: Certificate Final Exam", the shape of a real exam name.
- **The Attempts report fits its page (CPIT-515, Student Affairs).**
  - The grade header is "Grade/10.00" whenever most graded rows share that maximum, with bare grades beneath; one quiz on another scale no longer drops the header back to "Grade" — that row alone keeps its "/ 20.00". Maximums compare as numbers, so "10.0" and "10.00" are one scale.
  - The report uses the page's full width, like the other tabs, instead of a centred 1120px box.
  - Exam names wrap only between whole words ("MMGT608: Proctored Final Exam" no longer splits as "Pro / ctored").
  - The Status column sits next to the student, so a row's state is in view without scrolling.

# v1.18.0 — 2026-10-23
- **The Proctoring reviews pages, first round of Student Affairs' requests (CPIT-515).**
  - The "Proctoring reviews" link in the top navigation, and the one on the profile page, open the Attempts report on All attempts instead of the review queue.
  - One name for each decision everywhere: the attempts report's "Mark reviewed — no concern" on a held attempt is now "Release — no concern", like the individual report's "Release grade hold" and the Held certificates page's "Release"; "Escalate to integrity case" is "Confirm violation", as the other two pages already said. Signing off a flagged attempt, which has no hold to release, keeps "Mark reviewed — no concern".
  - The grade column reads as the quiz results report does: "Grade/10.00" over bare grades ("8.00") whenever every graded row on the page shares that maximum; a page mixing quizzes with different maximums keeps "Grade" and each row's "8.00 / 10.00".
  - A "Started" column gives the exam date (the attempt's start, in the results report's format), in place of "Last activity".
  - The table is two columns narrower — the Moodle ID sits under the student's email, and course and quiz share one column — and its actions column stays in view when the table still has to scroll sideways.
  - Released and confirmed holds now say who decided them and when ("Released by … on …", "Violation confirmed by … on …", "Failed automatically on …"), as signed-off attempts already did; only sign-offs were attributed, which is why some reviewed rows showed a name and others did not. A release or confirmation with no reviewer recorded says just that — an automatic release, or a reviewer whose details were erased under the privacy API, which zeroes the reviewer (Codex review) — rather than claiming it was automatic.
  - The Held certificates page's Certificate column says "No certificate at stake" without the redundant "Grade withheld" — every row there is a held grade.

# v1.17.2 — 2026-10-23
- **Phone detection starts on the attempt page (CPIT-484, Student Affairs).** Stephanie's retest on dev in Chrome held a phone up through two webcam captures, and the report still said the detector "never reported that it started". v1.12.42 got TensorFlow.js and COCO-SSD past RequireJS, but on the attempt page they then ran into face-api.js: it bundles TensorFlow.js core 1.7 and keeps that engine in the page-wide `window._tfengine`, TensorFlow.js 4.22 adopts whatever engine it finds there, and both versions look it up again on every operation. COCO-SSD's load therefore failed ("n is not a function", in face-api's engine) and the failure went only to the browser console; handing the global to TensorFlow.js 4 instead stops face detection. Reproduced on dev's own files with face-api loaded first. Phone detection now runs in a hidden same-origin iframe (new `phoneDetector` module, replacing `globalScript`): the libraries load in a window of their own with their own engine, and each check draws the webcam frame onto a canvas there. Checked on dev's files: face-api and COCO-SSD detect side by side, and COCO-SSD finds the phone in photos of a phone held in hand at 0.72–0.99. If phone detection still cannot start, the browser now records why (a neutral `phone_detection_unavailable` event, never scored), and the report's "Not monitored for this attempt" line quotes it — "the detector could not start in the browser, which reported: …" — instead of the reason only reaching the browser console.

# v1.17.1 — 2026-10-23
- **"Started" reads like the quiz results report, and account age is measured at the attempt (CPIT-475, Student Affairs).** The course proctoring report's Started column printed Moodle's long default date ("Thursday, 16 October 2025, 7:59 PM"), so it never matched the results report next to it; it now uses the results report's own format — core's `strftimedatetime` with its comma dropped, in the reader's timezone — so it follows each site's language pack the way the results report does. "Account age" on that report and on the Exam integrity review page counted to today, so it kept growing while an attempt waited for review and could not show that an account was made days before the exam; it is now the account's age when the attempt started, headed "Account age at attempt", and sorts by it. The signup date stays in the cell's tooltip.

# v1.17.0 — 2026-10-23
- **"Escalate to integrity case" works for site administrators (CPIT-513, Student Affairs).** Clicking Escalate, Mark reviewed or Sign off on the review page as a site administrator ended in "Coding error detected … The theme has already been set up for this page". For administrators the page is set up as a Site administration page, which loads the theme, and the decision then called `require_login()` with the quiz's course, which tries to move the page to that course. The decision now checks the review capability on the quiz itself, which is what authorised it all along (a prohibition on one quiz still blocks it), and leaves the page alone; reviewers without site administration were never affected.
- **Messages to students can greet the student by name, and ID exception emails can name the course (CPIT-512, Student Affairs).** Every message in "Messages to students" can now use `[firstname]` and `[fullname]`; the subjects of the review messages (held, released, violation confirmed, automatically failed), which named no exam, can use `[quiz]` and `[course]`; and the two ID exception emails can use `[course]`, where they carried only the quiz name — often just "Final Exam". These are optional: the edit page lists them after the placeholders a message must keep, marked "optional", with samples in the preview, and an edit may use them or not. The `[quiz]` and `[course]` descriptions say what each becomes, so a message can name the exam as "[quiz] in [course]".
- **The Moodle app's notice never sends a blocked student to the phone browser (CPIT-454, Codex review).** Where the site blocks phones that would need a screen share, a student with a per-student screen-share waiver was told to open the exam in the phone's browser, which then turned them away: the block applies the configured requirement, not the waiver. The notice now follows the same check and sends them to a computer.
- **The support address setting says what is sent to it (CPIT-476, Codex review).** The "ID exception contact email" description still promised that the plugin never emails the address. Since v1.15.2 it receives students' reference photo requests, and it has been the Reply-To of student messages since v1.12.42; the description now says both, and what an empty value does.

# v1.16.1 — 2026-10-23
- **The at-stake label weighs the student's other attempts too (CPIT-463, Student Affairs).** v1.12.39 labelled a held failing attempt "Grade withheld — no certificate at stake", but only when it was the student's sole finished attempt; with an earlier attempt on record it kept "Review required — grade/certificate held", which is what Stephanie's retest hit (a 1.15/10 second attempt after a passing first one). The check now works out the quiz grade both ways — this attempt released, and voided — under the quiz's grading method over all the student's finished attempts, scoring confirmed or automatically failed attempts as zero as the hold enforcement does. A certificate hangs on the review only when releasing passes the quiz and voiding fails it; otherwise the hold reads "Grade withheld — no certificate at stake" on the per-quiz report, the attempt panel and the Held certificates page. When another of the student's attempts is still under review or ungraded, the outcome is open and the plain label stays. The Exam integrity review dashboard's status column, which said "Certificate withheld" for every active hold, now says "Grade withheld" for these.

# v1.15.2 — 2026-10-22
- **Photo reset requests go to student support, and replies reach a person (CPIT-476, Student Affairs).** With a student support address set (the "ID exception contact email" setting), a student's request for a new reference photo is emailed to that address alone, instead of a copy to every reviewer: the team works one shared inbox, with Reply-To set to the student so answering reaches them. The request is still a row on the Photo reset requests tab, and a site without an address keeps notifying the reviewers. The notification a student gets about the outcome (photo reset, request declined, photo replaced) now has Reply-To set to the support address, where a reply used to go to the site's noreply address. The "My proctoring photo" page shows when the photo was taken and when a request was sent in the institution's timezone with the zone named, like every other proctoring date.

# v1.15.1 — 2026-10-22
- **The Moodle app tells students to take a proctored exam in the browser (CPIT-454).** The app cannot run proctoring, so it blocks the attempt with its own "This quiz can't be attempted in the app" notice, which Student Affairs found students would read as an error. The first thing the app now shows on a proctored quiz is our own line: the exam cannot be taken in the Moodle app; tap "Open in browser" to take it in the phone's web browser, where the webcam checks work. Where the site requires or blocks screen sharing on phones and the exam shares the screen, it says instead that the exam needs a laptop or desktop computer, since a phone browser could not take it either. The quiz page in a browser is unchanged.

# v1.15.0 — 2026-10-22
- **The message editor shows its placeholders and a preview, and messages can carry links and lists (CPIT-512, Student Affairs).** From Stephanie’s first test on dev. The edit page now opens with a table of the message’s placeholders: what each becomes, a sample value, which part it can go in, and an Insert button that puts it at the cursor. Below the fields, a live preview shows the message as the student receives it, with sample values, as it is typed. Messages stay plain text, but their HTML version (notifications and the HTML part of emails) now keeps every line break, so a list typed one item per line arrives as one, and turns full web addresses and email addresses into links; the text is escaped, which also closes an old gap where the HTML of a reviewer’s photo-reset request carried the student’s reason unescaped. On the page, links are underlined rather than told apart by colour alone, the way back is a button, and edit times are shown in the institution’s timezone with the zone named, like every other proctoring date.

# v1.14.0 — 2026-10-22
- **Student Affairs rewords student emails and notifications in Moodle (CPIT-512).** Every message's wording was a language string that only a site administrator could change, under Language customisation, and only by knowing its key; the catalogue of messages lived on GitHub, where Student Affairs could not find it. A new "Messages to students" page, a tab on the Proctoring reports page (and in the site administration tree), lists each email and notification TaView sends a student: when it is sent, how (a Moodle notification and email, or email only), which settings control it, and the wording in use now — hold placed, released, violation confirmed, automatically failed (high risk or face out of frame), reference photo reset, declined or replaced, and ID exception approved or declined. Staff with the new `quizaccess/proctoring:editstudentmessages` capability (managers by default; to be granted to the Student Affairs role) edit each message's subject and body there. Placeholders are written as [quiz], [course] and so on, and an edit cannot drop one or invent one; "Reset to default" restores the shipped text. Messages are sent with the edited text from then on, and the per-student report keeps showing the exact words that were sent. The edited wording is one text for every recipient, whatever their language. In-exam warnings are out of scope and stay on Language customisation.

# v1.13.0 — 2026-10-22
- **The exam can end when the face keeps leaving the frame, after escalating warnings (CPIT-510).** Student Affairs asked for a rule that removes a student from the exam once their face has left the webcam frame a set number of times, with a warning each time before that. A new site setting, "End the attempt when the face leaves the frame" (off by default; 2 to 10 times), counts face pauses — the quiz blurred because no face was in view — that last at least a configured number of seconds (5 by default, on top of the six or so seconds of missed checks before the pause begins), so a glance at scratch paper never counts. Each one shows the next warning in the sequence Student Affairs drafted — first, "again" with how many remain, final, then the end — on the pause notice and on a banner that stays once the face is back. The server keeps the count, so reloading or moving between pages resets nothing, and a pause carried across a page change counts once; only the server can decide that the attempt has ended. The page then submits the attempt with the answers on it; if the page never does — closed, crashed — the next attempt page, or a scheduled task after two minutes, submits it server-side. What happens next is a site setting: hold the grade and certificate for review (the default and the recommendation: in-browser face detection misses faces in poor light, with glasses or at some camera angles, and a reviewer can check the webcam frame of every pause), fail the attempt automatically, or only submit it; holds and failures start the retake lockout where it is configured. The rule and its consequence are stated on the quiz page before the exam starts, each quiz can set its own number or turn it off, and a per-student override can waive it as an accommodation. The report shows how many pauses counted and whether they ended the attempt, the student is told after submission why the attempt ended, and every warning shown is logged with the other student messages. All the wording is in language strings, so Student Affairs can change it through language customisation.

# v1.12.42 — 2026-10-22
- **Phone detection actually starts (CPIT-484).** Student Affairs held a phone up to the webcam on dev and nothing was flagged; the report said the detector never started. TensorFlow.js and COCO-SSD are UMD bundles, and on a Moodle page — which always runs RequireJS — a plain script tag made them register anonymous AMD modules instead of setting `window.tf` / `window.cocoSsd`, so the model never loaded (RequireJS logged "Mismatched anonymous define() module"). The libraries are now fetched and run as inline scripts with RequireJS's `define` and `require` hidden only for that synchronous run (new `globalScript` module), so they land on `window` and no module RequireJS loads in the meantime can see them missing. Checked against the files deployed on dev: the model loads and finds "cell phone" at 0.95–0.99 confidence in photos of a phone held up to the camera.
- **Questions about a confirmed violation or an automatic failure go to student support, not the instructor (CPIT-481).** At Student Affairs' request, the confirmed and automatically-failed notifications — and the confirmed notice on the quiz page — now end "If you have questions, please send a message to contact@saylor.org." The address is the site's student support contact (the "ID exception contact email" setting, already the Reply-To on these messages); a site with none configured keeps the instructor wording.

# v1.12.41 — 2026-10-22
- **The proctoring JavaScript bundle is rebuilt whole.** v1.12.40's merge left Git conflict markers inside the built `proctoring.min.js` (the source was fine), and because Moodle concatenates every plugin's JavaScript into one file, the syntax error stopped ALL of Moodle's JavaScript site-wide — invisible menus, dead drawers and editors on every theme. The bundle and its source map are rebuilt from the intact source, which carries both v1.12.38's helper claim and v1.12.40's camera recovery.

# v1.12.40 — 2026-10-21
- **A killed camera recovers instead of blurring the exam (CPIT-507).** Safari stops the webcam when another capture starts: the screen-share re-prompt at exam start left the camera black, and the face-visibility check read those black frames as a hidden face and blurred the quiz. The attempt page now re-acquires the camera when its track ends or stays muted (capped with backoff, so two captures that truly cannot coexist do not fight), and the face check skips frames from a dead or muted camera — that is a camera problem, reported as such, not a student hiding their face. Helps every browser; Safari still needs an in-person retest.

# v1.12.39 — 2026-10-21
- **A held failing attempt says what is actually at stake (CPIT-463).** An attempt scoring below the quiz's pass grade earns no certificate whatever the review decides, yet its hold read "Review required — grade/certificate held" like every other — Student Affairs flagged the mislabel while testing. Such attempts now read "Grade withheld — no certificate at stake" on the per-quiz report, the attempt panel and the Held certificates dashboard, and the dashboard groups them after the holds a certificate actually hangs on. The review machinery itself is unchanged: they are held, reviewed and released exactly as before.

# v1.12.38 — 2026-10-21
- **Screen sharing ends when the exam does (CPIT-508).** The persistent helper window that keeps the screen share alive across quiz pages never learned the exam was over, so students had to find the browser's own "stop sharing" control after submitting — and most reasonably assumed submission ended it. The pages after submission now tell the helper the attempt is finished: it stops the share, says the exam has been submitted, and closes itself. The helper knows which attempt it serves (every attempt page claims it, a preflight included), so a shutdown can neither miss a redirect flow nor end the next attempt’s share.

# v1.12.37 — 2026-10-21
- **Photo reset requests have a workplace, and students hear the outcome (CPIT-476).** A student's request for a new reference photo was an email blast to every reviewer, with no way to see who was handling what, directions that pointed at a profile Moodle cannot navigate from, and silence toward the student afterwards. Requests are now queue rows on a new "Photo reset requests" tab of the Proctoring reports page: Reset and Decline mark the row with who decided it, a staff reset from anywhere closes the student's open request too, and the student is notified either way — including when staff reset a photo nobody asked about. One request at a time while one is open, instead of one a day. The student's "My proctoring photo" page shows the photo at working size with the date it was taken, and a pending request is rendered page state — with the expected turnaround and the support contact — rather than a dismissible banner. The reference-photo 3-2-1 countdown is now a large overlay on the camera box; as small text below it, testers took ten exams to notice it. Every path that removes or replaces the photo — a queue decision, a staff reset or upload, automatic retirement — answers the open request under one per-student lock, so a stale request can never be approved against a replacement photo.

# v1.12.36 — 2026-10-21
- **The proctoring report speaks the results report's language (CPIT-475).** Student Affairs reads the two side by side, and every difference read as an error. The Summary tab now embeds core's own attempt summary — the very renderer the results page uses — so labels ("Completed", "Duration"), date format, timezone, the Marks row and the grade's percentage can never drift again. The course report follows suit: "Last name" for "Surname", a "Started" column showing the attempt's start exactly as the results report formats it, "Grade/<max>" with the bare grade as the value so exports need no cleanup, "Review attempt" as a button, and Delete rendered last, still a de-emphasized muted link, instead of sitting between the two review actions. The list exports to CSV from a new Export button, unpaged, through the same row pipeline the screen uses.

# v1.12.35 — 2026-10-16
- **A confirmed AI review of a desktop capture raises the score for a reviewer (CPIT-483).** Student Affairs ran an exam with Gemini open beside it: the desktop captures showed it, the AI analysis next to the captures described it, and the risk score only counted tab switching. A new review-only factor, "AI review confirmed a desktop capture" (20 points, cap 40), counts the completed event-level AI reviews of desktop captures whose decision is highly_suspicious — webcam-frame reviews never count, and a queued, failed or inconclusive review scores nothing, so the promise that a model failure cannot inflate a score stands. Review-only means it can hold an attempt for a reviewer but never contributes to automatic failure; the finding card shows the confirmed captures themselves, and the factor reads "not monitored" where event AI review is off. Because these reviews finish in cron after submission, a late confirmed verdict now re-evaluates the attempt: it can open the hold the submission-time check could not see (finished attempts only, decided holds untouched), refreshes an active hold's stored score under its lock, and the automatic release rechecks the ceiling against the row it locked. Hold creation is serialized under the student's hold lock so the submission check and the late re-evaluation cannot double-hold an attempt.

# v1.12.34 — 2026-10-16
- **A busy mouse no longer talks the exam's evidence channel into a corner (CPIT-503).** Working beside a second window, the pointer crosses the exam window's edge constantly, and every crossing logged two unthrottled context events — one Student Affairs attempt sent 483 in ten minutes. That tripped the server's flood protection (120 events a minute), which refused everything that followed with a generic error the upload queue treats as permanent: real uploads were silently dropped — including the "message shown to the student" log rows, so the banners the student reported seeing were exactly the ones the report could not show — and the coverage banners stayed up, toggling, for the rest of the exam while every webcam capture was in fact delivered. Four fixes: the mouse boundary pair now logs once per 30 seconds and counts the crossings in between (`suppressedcrossings` on the next logged pair); the flood protection answers `ratelimitexceeded`, which the queue retries with backoff instead of dropping; the coverage banners stand down once uploads have been healthy for a few minutes instead of outliving the hiccup; and the banners themselves are now logged to "Messages shown to the student". Under capacity pressure the queue also drops mouse context before captured evidence.

# v1.12.33 — 2026-10-16
- **A debug toggle shows testers what the ID check read and why it decided (CPIT-502).** Testers could only see pass/fail, so an odd name read — "RICE", "SIGNATURE OF THE HOLDER" — gave them nothing to report beyond "it failed". A new site setting (off by default, for test sites) adds a diagnostics panel to the precheck after every ID check, passed or failed: the name read from the document (and its romanized form when different), the profile name variants it was compared against, the matched variant and the provider's reason, each score beside its threshold with the gate's verdict — passed, failed, not checked, carried by the strong face match, or advisory — and the result; a retry or provider error says no decision was made instead of inventing gate verdicts for scores that never ran. The lines are built server-side from the same shared decision evaluation the verdict comes from, so the explanation cannot disagree with the outcome, and the webservice response carries nothing extra while the toggle is off.

# v1.12.32 — 2026-10-16
- **A deleted attempt takes its proctoring records with it (CPIT-464).** Deleting an attempt removed its grades but left its proctoring rows: the per-quiz report kept showing the student with an attempt link that goes nowhere, and the captures stayed stored (found by Student Affairs on dev). The attempt_deleted event now queues the attempt's capture rows for the image deletion task and drops any active hold on the attempt — left in place it would hold the gradebook empty and locked forever with nothing to review; decided holds stay as audit. The report's user lists only count rows whose attempt still exists, so earlier orphans disappear at once, and the abandoned-precheck task sweeps orphaned rows into the deletion queue and retires holds whose attempt was bulk-deleted (course resets fire no deletion events).

# v1.12.31 — 2026-10-16
- **A held attempt reads as held everywhere, and says so (CPIT-463, second round).** Student Affairs' end-to-end hold test found three gaps. The quiz page showed the underlying grade: the hold emptied and locked the gradebook but left quiz_grades, which the quiz view reads — the quiz-level grade row is now removed while a hold is active, release and confirm rebuild it, and a regrade that recreates it is re-masked. Nothing told the student a hold existed: a new hold-created notification (own provider, own site setting, on by default) goes out once per hold, naming the review window. And Moodle could mark the course complete — and email the student — during submission processing before the hold emptied the grade: the hold now retracts that stale completion, honoring the course's aggregation rules, so the completion message arrives at release time, when it is true.

# v1.12.30 — 2026-10-16
- **A phone allowed to proceed gets advice, not told to switch devices (CPIT-487).** When the site lets phones through, the screen-share step is skipped and setup completes — but the device notice still said to switch devices before starting, beside "Setup complete — ready to start". A handheld that can proceed now reads that the exam can run here with the screen check skipped and a computer recommended; the switch instruction stays wherever screen sharing is genuinely required, where it is accurate.

# v1.12.29 — 2026-10-16
- **The Screen check box is draggable, and the chosen spot keeps for the exam (CPIT-498).** Every default placement covered something for someone: the top corner hid the navbar icons, and below the navbar it hides the avatar menu's entries. The box's position is now the student's choice: drag it anywhere, clamped onto the screen (a box dragged off screen would fail the check it exists for), and the spot is kept for the rest of the exam session — the setup page and every attempt page read the same stored position. A tooltip says it can be moved and must stay visible. Without a chosen spot, the previous defaults stand.

# v1.12.28 — 2026-10-16
- **Uploaded ID photos work for the files phones actually produce (CPIT-501).** Some students' JPGs were rejected while others' were fine: the upload path sent the file's own bytes, and the server's caps fell exactly between device families — a stock iPhone photo (4032×3024) sits 1.6% over the 12-megapixel cap while a typical Samsung photo (4000×3000) passes, high-resolution modes pass the 8MB cap, and an iPhone export is often HEIC bytes in a file named .jpg. All of it surfaced as Moodle's "Invalid parameter value detected" dialog. Uploads are now decoded and re-encoded in the browser exactly like the camera path (scaled to at most 1600px on the long edge, JPEG), which removes the size, pixel and type questions in one move; a file the browser cannot decode (HEIC outside Safari) gets a plain instruction to use the ID camera button or a JPG/PNG. On the server, a rejected ID image now answers with that instruction (or the too-large message) instead of throwing, for clients that bypass the normalisation; the page-captured live image still throws, because its failure really is a coding error.

# v1.12.27 — 2026-10-16
- **The screen check survives a blue-shifted capture (CPIT-498, second occurrence).** A correct share on dev was still rejected after 1.12.24 — and this time the new diagnostics said why: the captured frame came through with its blue channel roughly halved (as Windows Night light does at scanout), so the magenta and cyan swatches, whose colour boxes both require blue above 140, read as nothing while yellow survived; one missing hue fails the whole check. Each swatch is now also recognised by its hue shape — which channels dominate which — which survives uniform warming and dimming. The colour boxes stay, the three-hues-in-one-window rule and the area floors stay, and the too-small-specks test still rejects; a new test pins the exact blue-halved frame from dev as accepted.

# v1.12.26 — 2026-10-15
- **Managers can edit the proctoring settings without site administration.** The `quizaccess/proctoring:manageadminsettings` capability (1.8.0, granted to managers by default) was meant to open the settings, but Moodle only builds the module settings tree for `moodle/site:config` holders, so `/admin/settings.php?section=modsettingsquizcatproctoring` was never in a capability holder's tree (the 1.10.2 known limitation). The plugin now serves the same pages itself at `/mod/quiz/accessrule/proctoring/adminsettings.php`: the settings and the risk factor scoring pages, built from the same `settings.php`, saved with the same validation and config-change logging, with tabs to Overall reports and the users list. Credential fields (Turnstile secret, AI and ID verification API keys) and the whole AI review section are never built for a capability holder — not hidden, absent — exactly as before. A site administrator opening the page is sent to the real admin page. Capability holders get a "Proctoring settings" link on their profile, next to the review-queue link. Tests pin that both pages grant the capability holder, refuse everyone else, carry no credential field, and that saving writes only the settings the page defines.

# v1.12.25 — 2026-10-15
- **The Screen check box no longer covers the corner menus (CPIT-498).** Student Affairs' actual complaint: the box sat in the very top right corner, over Moodle's search, notification and user-menu icons. It now sits just below the fixed navbar — on the exam setup page, and wherever the attempt page's marker falls back to the corner (the attempt page otherwise keeps docking it beside the quiz navigation). It must stay somewhere on screen: it is what the screen check looks for in the shared screen.

# v1.12.24 — 2026-10-15
- **The screen check tolerates colour-shifted displays, and failures diagnose themselves (CPIT-498).** Student Affairs shared the correct screen and was still told "The shared screen does not show this quiz page". The check looks for the "Screen check" marker's three colour swatches in the captured frame, and matched them against near-exact colours: Night Shift, True Tone or a colour-managed capture warms the swatches past those thresholds, failing an entirely correct share. The thresholds now allow that shift — all three hues must still land together in one small search window, so unrelated desktop content does not pass. When the precheck still rejects a share it now logs what the scan saw (frame size, brightness, how much of each swatch colour was found — never a screenshot, since no attempt exists yet), so staff can tell a wrong monitor from a black capture or a colour shift. A share coming through black gets its own message pointing at the browser's screen-recording permission instead of the misleading wrong-monitor one, and the wrong-monitor message now says to keep the Screen check box uncovered and turn off display colour filters before retrying.
- **Two fixes from Student Affairs' reviewer-only testing (CPIT-474).**
  - **The ID exceptions queue crashed once it had rows.** The per-row Approve and Decline links were built with an array URL parameter, which Moodle refuses ("Url parameters values can not be arrays!"), so the page died the moment a pending request existed — for site administrators too. The links now carry the request under its own single-value parameter.
  - **Reviewers were turned away from every per-student report.** The reviewer role granted course access and every report capability, but not `mod/quiz:view` — enrolled users get that from their course role, and a cross-course reviewer is enrolled nowhere, so every quiz counted as not visible to them and `require_login()` rejected the report page. The role now grants it. Re-run `cli/create_reviewer_role.php` on an existing site to update the role.
# v1.12.22 — 2026-10-15
- **Hold-decision notifications are visible to staff (CPIT-481).** Student Affairs asked what students are told about held grades and certificates, and where to see it. Students are messaged only when a hold is decided — released, confirmed, or automatically failed — through Moodle notifications and email (each can be turned off in the student's notification preferences). Nothing is sent when a hold is created. The per-student report now has a "Notifications sent to the student" section listing every hold-decision notification sent to that student for that quiz: when it was sent, the exact words, and when Moodle marked it read ("Mark all as read" also does that, so it is not proof the student read the words). Each send now writes the plugin's own audit record, so the list survives Moodle's notification cleanup, which deletes old notification rows (Codex review); notifications sent by earlier versions are read from Moodle's notifications table, matched by the quiz link they carried, for as long as that cleanup keeps them. `STUDENT_MESSAGES.md` now says when each email or notification is sent, through which channels, and which settings control it.

# v1.12.21 — 2026-10-12
- **Phones and tablets are told to use a computer for screen sharing (CPIT-495).** A student on an Android tablet was told "This browser does not support screen sharing. Use a supported browser such as Chrome or Edge" while already using Chrome, and tried several browsers. No browser on a phone or tablet can share the screen. Chrome on an Android tablet usually asks for the desktop site, so the server cannot tell it from a computer and the phone/tablet setting does not apply to it. When screen sharing is unavailable on a touch device, the setup page, the attempt page and the screen-sharing window now say: "Screen sharing is not available on phones or tablets, in any browser. To take this exam, use a Windows or Mac computer with Chrome or Edge. If you cannot use a computer, contact student support." A computer without screen sharing still gets the browser advice.
- **Tablets the server takes for computers now follow the phone/tablet setting.** When the site lets phones and tablets skip screen sharing (`mobilescreensharemode` = bypass), the setup page of such a tablet reports it and reloads without the screen-sharing step, as a detected tablet gets. The server accepts the report only in bypass mode and only from a browser that a tablet in desktop mode could be (Linux or Mac, never Windows or ChromeOS), and it lasts for that browser session. Each report is logged as "Screen sharing skipped on a tablet" with the browser's user agent, and the attempt's monitoring record shows screen sharing as skipped.

# v1.12.20 — 2026-10-12
- **The capture grid no longer lists rows that are not captures (CPIT-488).** Every load of an attempt page writes an image-less row, the report record for that page. The per-student report listed those rows with the webcam captures, so an attempt showed one "unavailable" capture for each page the student opened (shown as "No image was received for this capture" since 1.12.17). They also counted as "not analysed" in the identity verdict. The grid and the verdict now use only the captures. This is the likely cause of the unavailable captures Student Affairs reported. Captures whose image file is gone still show the reason.

# v1.12.19 — 2026-10-08
- **"Proctoring reviews" in the top navigation for reviewers (CPIT-492).** The review queue was only linked from the Reports section of the reviewer's own profile page, which a Student Affairs tester could not find: the Reports item in the user menu is Moodle's custom reports. Anyone who can review across courses (the Proctoring reviewer role, or a site administrator) now sees "Proctoring reviews" in the navigation bar on every page. Students and teachers without the capability see nothing new. The check is remembered in the session for five minutes, so a newly assigned role shows within that time. The profile link stays.

# v1.12.18 — 2026-10-07
- **A plain-language baseline of the live settings (CPIT-489).** `cli/baseline.php` prints, as Markdown:
  - what stops a student from starting;
  - what only flags an attempt (each factor with its points and cap, the detectors, the risk bands);
  - what holds a grade or certificate;
  - the retention periods;
  - the quizzes with their own settings, and the number of active per-student overrides;
  - every other setting.

  It only reads, and never prints credentials or private endpoints. Run on learn.saylor.org, its output is the baseline page for Confluence.
- **The "start low" pilot profile**: `cli/baseline.php --apply-pilot-profile --confirm` holds only Critical attempts for review and never fails one automatically. It changes only the grade action; detectors and what stops a student stay as they are. It is for after Student Affairs agrees the profile.
- **Optional feedback after the exam.** When the site has a student feedback form (`feedbackurl`), a student reviewing their own proctored attempt sees "Tell us how the proctored exam went". The link carries only the course id, quiz id and `source=afterexam`.

# v1.12.17 — 2026-10-07
- **A capture whose image is missing says so (CPIT-488).** Reviewers saw broken or "unavailable" images for some webcam captures. The per-student report now checks, in one query, which capture images are still stored. A missing one shows a placeholder with the reason instead of a broken image: either no image was received, or the file is no longer stored because it was deleted or its upload did not finish.
- The cause of the captures Student Affairs saw still needs one affected attempt link, so the files and the server's response for those captures can be checked on learn.saylor.org.

# v1.12.16 — 2026-10-07
- **Supported browsers are stated where students start (CPIT-487).** The quiz page and the device-readiness page now say:
  - Chrome or Edge on a Windows or Mac computer is recommended, for full monitoring;
  - Firefox works, without the second-monitor check;
  - Safari works but has had less testing;
  - phones and tablets are not recommended.

  The wording is a language string (`supportedbrowsers`), so Student Affairs can adjust it without a release.
- **Staff can reset a student's photo ID verification on a quiz** from the per-student report, with a required reason. This is for support, and for repeat testing, which was blocked before. The checks are kept as they were, so they still show which earlier attempts were verified (the SIS export reads them). A reset marker stops any older pass being used for a new start, and the reset is logged with who did it and why. It needs `manageoverrides` on the quiz.
- Not code: reproducing the iPhone Safari photo-ID failure and Safari desktop camera coverage, and filling in the browser test matrix, need devices. IT and Student Affairs will do them on dev.

# v1.12.15 — 2026-10-07
- **The audio factor is removed, not built (CPIT-486).** Nothing in TaView ever listened to the microphone during an attempt, so the factor could never score. Since CPIT-467 it showed as "Not available". It is now gone from scoring, the risk factor settings and the report, and its stored settings are removed on upgrade.
- Audio flags are among the noisiest signals in proctoring: TVs, family, traffic, reading aloud, assistive technology. They would fall hardest on students who test in shared spaces, and recording audio would add another data stream to justify. If Student Affairs wants audio for specific high-stakes exams later, it should come back as review-only evidence with explicit consent.

# v1.12.14 — 2026-10-07
- **Screenshots: logged for context, not detected (CPIT-485).** A web page cannot reliably see a screenshot. The Snipping Tool (Win+Shift+S), the macOS shortcuts, the Game Bar, screen recorders and phone photos all happen outside the browser. The only thing a page sees is a PrintScreen key release, and only while the quiz has focus. That release is now logged as "PrintScreen key pressed" in the activity timeline for context. It scores no points and carries no screenshot.
- Recommended instead: large randomised question pools, question rotation, and, if Student Affairs wants it, a watermark with the student's name on the exam page so that leaked screenshots can be traced. That would be a separate ticket.

# v1.12.13 — 2026-10-07
- **Phone detection no longer fails silently (CPIT-484).** It needs TensorFlow.js and the COCO-SSD model in `thirdpartylibs/objectdetect`, which the plugin does not ship. Without them it did nothing, even when switched on. The settings page now shows **Phone detection model: Installed / Not installed** under the switch (installed means the libraries, the model and every weight file it names), and says what it can and cannot see: a phone held up in view, not one below the desk. The report already shows phone detection as not monitored when it did not run (CPIT-467).
- Installing the model files for a pilot on dev is a separate decision: about 12 MB of Apache-2.0 third-party code, either bundled in the plugin or deployed alongside it. With the files in place, pilot on 20+ test sessions before considering learn.saylor.org. Keep the factor low weight (12 points, cap 24) and for review only.

# v1.12.12 — 2026-10-07
- **The AI-tool factor says what it detects (CPIT-483).** It is now "Possible AI tool: side panel or AI link on the exam page". A side panel is inferred from the window shrinking, so it may also be bookmarks or developer tools; the description says to treat it as a reason to look, not as proof. Its description says that it only sees the exam page in this browser: AI used in another window, another app or on another device is not detected. No browser-based tool can detect that reliably. The description points reviewers to the evidence that does exist: the desktop captures taken while the student was away from the quiz (CPIT-471), and the time away. The tab/focus factor's description says the same, and the AI review settings use the same wording.
- The other parts of the ticket were already done or are not code:
  - The evidence frame for this event is fresh, not a cached one (CPIT-471).
  - The fixed "the image is the deciding evidence" text was removed (CPIT-467).
  - Turning on the speed factor (`speedreviewenabled`) and the exam-design measures (question pools, application questions, time limits, a written AI policy) are decisions for Student Affairs and AA.

# v1.12.11 — 2026-10-07
- **Per-quiz "Tools the exam allows" (CPIT-482).** A browser cannot tell which app a student switched to, so a desktop calculator was scored as leaving the quiz. The new quiz setting has three options:
  - **None (closed book)**: the default. Nothing changes.
  - **A calculator**: a calculator is shown on the quiz page (bottom left). Using it is not leaving the page, so it adds no risk. Switching to another app is still scored.
  - **Open resources**: leaving the quiz page is still logged and shown to reviewers, but the tab/focus factor is not scored for that quiz, and neither are the shortcuts that leave the page (Alt+Tab, Ctrl or Cmd with T, N, W, R or L). F12, DevTools and clipboard shortcuts are still scored.
- Which setting each exam uses is a Student Affairs and AA policy decision, and the handbook should match. An allowlist of desktop apps is not possible from a browser.
- The calculator parses arithmetic itself and never evaluates the student's input as code.

# v1.12.10 — 2026-10-07
- **Staff can see the warnings a student was shown (CPIT-481).** In-exam warnings were browser banners only, so an appeal like "the system told me X" could not be checked.
  - The exam page now logs `warning_shown` when a warning appears and `warning_cleared` when it goes, with how long it was up. This covers quiz not in view, wrong screen, screen sharing stopped, multiple monitors, and "face not found".
  - The per-student report has a **Messages shown to the student** list: when each message appeared, what it said, and for how long. The quiz blurring for no face in view is listed too.
  - Warning events carry no screenshot and never count towards the risk score or the activity totals.
  - A warning is logged just after the event that caused it, so the evidence is uploaded first.
- `STUDENT_MESSAGES.md` lists every student-facing message by where it appears, for Student Affairs to review the wording. Moodle's language customisation changes any of them.
- Messages during setup are not logged. They are shown before an attempt exists, and setup data is deleted within 24 hours when no attempt follows (CPIT-464).

# v1.12.9 — 2026-10-07
- **Approved ID exceptions show the student's reason (CPIT-480).** Approving a student's ID-exception request used to record one fixed justification, so the Manage overrides table never showed why they asked. The justification now carries the student's chosen reason, their own explanation, any alternative documents they offered, and an optional note from the reviewer. The ID exceptions queue has a note field for that.
- The rest of the Manage overrides feedback is already built in 1.12.0, waiting for release to learn: profile links, separate student, email and ID columns, times in ET with the zone shown, and the Justification column.

# v1.12.8 — 2026-10-07
- **Students can go back in the exam setup (CPIT-479).**
  - A **Back** button opens the previous finished step.
  - A step opened from Back or from the list on the left stays open, even while the student changes it, until they press **Continue**. It used to jump back to the current step at the next change.
  - The privacy notice and the honesty statement can be opened from every step.
- Cancel now reads **Leave and withdraw consent**. Its tooltip says that webcam photos from setup are deleted within 24 hours (CPIT-464), and that a completed photo ID check is kept for the period in the privacy notice.

# v1.12.7 — 2026-10-07
- **"Photo ID", with what counts as one (CPIT-478).** The ID step, its buttons and all its messages, including the face and name failure messages, now say "photo ID". The step gives Student Affairs' definition: "Your photo ID should include your full name and a photograph, such as a passport, driver's license, government-issued ID, work-issued ID, or school-issued ID."
- **Launch instructions and help links are settings.** Saylor's wording no longer needs language customisation. The new settings are all empty by default, which shows nothing:
  - **Exam launch instructions** (HTML): shown on every proctored quiz page above the start button, and as plain text in the Moodle app.
  - **Photo ID requirements page**: linked from the photo ID step.
  - **Screen sharing help page**: linked from the screen-sharing step.
  - **Exam setup help page**: linked from every setup step.

# v1.12.6 — 2026-10-07
- **ID name matching no longer gives names in other scripts a silent 0 (CPIT-477).** The verification service erased every letter outside a-z before comparing names, so a Cyrillic, Arabic or Chinese name always scored 0. The plugin also sent name variants and transliteration hints that the service ignored.
  - The service now keeps letters of every script and compares the ID text with every name variant Moodle sends.
  - Moodle sends a Latin transliteration of a name written in another script.
  - The service romanises Cyrillic and Greek names the way passports print them.
- The ID text reader (Amazon Rekognition) reads Latin, Cyrillic and Arabic script. A name is compared as read, with Cyrillic look-alike letters folded to Latin, and romanised, and the best comparison counts. When no name can be read from the ID, or the two names are in scripts that cannot be compared, the report says so ("Not readable", with the reason) instead of a 0 that looks like a measured mismatch.
- The name check stays advisory by default: a strong face match passes and the name score is recorded. Profiles do not need legal names.
- Verification service: name matching moved to `name_matching.py`, shared by the Lambda and the ASGI bridge. The Lambda ZIP now contains both files.

# v1.12.5 — 2026-10-07
- **Students see and confirm their reference photo before it is kept (CPIT-476).** The first clear photo of a student's first proctored exam used to be saved silently. The student is now given a 3-2-1 countdown, then sees the photo, with what it is used for and how long it is kept. They choose **Use this photo** or **Take another photo**. Nothing is saved until they choose to use it. When the ID check passed, its live photo is offered the same way. That photo was already compared with the ID.
- **My proctoring photo** (linked from the student's profile) shows the reference photo on file and how long it is kept. The student can ask Student Affairs for a new one, once a day. The request goes to everyone with the cross-course review capability, or to the site administrators if nobody has it, and is logged.
- **Staff can reset a reference photo without admin rights.** The per-student proctoring report has "Reset reference photo" for anyone who can review holds. A reason is required, and the reset is logged with who did it and why. The student takes a new photo at their next exam.
- `validate_face` has a new optional parameter `confirmreference`, default 1. The precheck sends 0 to ask before keeping a first photo.

# v1.12.4 — 2026-10-07
- **Decide a hold from the quiz attempt page (CPIT-475).** Reviewers used to switch between the attempt review and the proctoring report. The proctoring panel on the attempt review page now also shows:
  - the flagged moments, with their times;
  - a strip of the flagged webcam captures (no face, or not matching the reference photo);
  - for a reviewer who may decide it, Release and Confirm violation buttons on an active hold. They return to the attempt.
  - a link to the full proctoring report.
- The per-student proctoring report starts with the quiz attempt's status, start and finish times, time taken and grade, and links to the attempt review. Per-question time isn't shown: Moodle records when each answer was saved, not how long a question was on screen.
- The panel is added through Moodle's output hook (`db/hooks.php`). It replaces the legacy `standard_after_main_region_html` callback.

# v1.12.3 — 2026-10-07
- **A cross-course review queue for Student Affairs, without site administration rights (CPIT-474).** The Overall reports page used to open only for site administrators. It now also opens for the new capability `quizaccess/proctoring:reviewacrosscourses`, given at system level or on a course category. Each list on the page shows only the courses where the viewer has the matching capability: the review queue needs `reviewriskholds`, the attempts report `viewreport` or `reviewriskholds`, and ID exceptions `manageoverrides`. A reviewer on one category sees that category's courses.
- The page now opens on the **review queue**: holds waiting for a decision, oldest first, so the one closest to automatic release is at the top. It has a "Released automatically" column showing the days left, and one-click Release and Confirm violation buttons. Confirm still asks first. Each decision checks the capability on the quiz again.
- The queue can be downloaded as CSV.
- `cli/create_reviewer_role.php` creates the "Proctoring reviewer (Student Affairs)" role. Running it again resets the role's capabilities. The role can review and decide holds, read the proctoring and quiz reports, manage per-student overrides, and open the courses it reviews without being enrolled. It has no site configuration rights. The script never assigns the role to anyone.
- Reviewers reach the queue from **Reports** on their own profile.

# v1.12.2 — 2026-10-07
- **The proctoring report opens quickly on large quizzes (CPIT-473).** Staff reported waits of up to ten minutes, and time-outs. The report used to work out the risk score of every student in the quiz, one at a time and about twenty database queries each, and look up each one's hold, AI review and event count, before showing the first 30. It now sorts and pages the list first and scores only the rows on the page, in bulk. Sorting by risk or by findings still scores every row, in bulk too. Event counts, attempt grades and account ages are one query each for the whole list.
- New indexes on captures (course, quiz, attempt), face-match warnings (course, quiz, student) and face crops (capture), which the report's queries used to scan the whole table for.
- Finding a student's reference photo reads that student's file instead of every student's. This was run once per row on the reference-photo users page and on every report and precheck.
- A report that takes longer than 2 seconds to build is logged to the server error log, with its size and sort only.

# v1.12.1 — 2026-10-07
- **A retention schedule for proctoring data (CPIT-472).** Student data is now kept as follows:
  - **Attempt evidence** (webcam captures, desktop screenshots, browser events, AI review results): 180 days after the attempt, and never while a hold on it is waiting for review. It used to be kept for ever by default. A site still on the old default of 0 moves to 180 on upgrade. A value an administrator chose is kept, including 0: a setting changed after install leaves a record in the config log, and the installed default doesn't.
  - **Photo ID images:** still 30 days, but now kept while a hold on that attempt is waiting for review. They used to be deleted even then, losing the evidence for an appeal.
  - **Reference photos:** deleted after 365 days without proctoring activity, unless the student has a hold waiting for review. The new setting is "Delete reference photos after days without proctoring". The student takes a new photo at their next exam. Reference photos used to have no limit. The last use is kept on the photo itself (new field `timelastused`), because the capture logs that show it are deleted sooner. Photos that already exist start their 365 days at the upgrade, since earlier capture retention may have removed the record of their recent use. Expired photos are deleted under the same lock a precheck now takes to register a new one, so a photo taken while the cleanup runs is not lost.
  - **Abandoned prechecks:** 24 hours (since 1.11.4).
- **Deleting a Moodle account now removes the user's proctoring data and files.** Before, only a data-privacy request did; an ordinary account deletion left captures, ID images and the reference photo behind. This runs in an ad hoc task.
- **The cleanup task no longer hides failures.** It used to catch and print every error, so a failed run looked successful. A failure now fails the task, so Moodle retries it and shows it as failed. The settings page shows when the cleanup last finished without an error.
- The privacy notice states the retention for ID images and reference photos, and that the data is deleted with the account.
- `PRIVACY_DATA_INVENTORY.md` lists what is stored, where, which processors receive it, and for how long, for the DPIA.

# v1.12.0 — 2026-10-07
- **One release line again (CPIT-466).** This release brings the Saylor SIS work (SIS-204), first built on the release/security-readiness-1.11.0 branch as 1.12.0 / 2026100200, together with everything on master up to 1.11.10. The release branch used a version lower than master and the same upgrade step master uses for the Student Handbook link, so the two could not both be deployed. Its logs index now runs in its own step, and a site already upgraded from the release branch gets the handbook link fix it skipped.
- **Share per-attempt proctoring summaries with the Saylor SIS (SIS-204).** A new read-only web service, `quizaccess_proctoring_get_attempt_summaries`, returns one summary per proctored attempt: the risk score and band (from the same risk calculator the reports use), capture, face-mismatch and violation counts, the ID check outcome (including `reused_pass` when an earlier pass on the same quiz covered the attempt), the grade-hold decision, the attempt-level AI review status and decision, whether a reviewer signed the attempt off and whether that sign-off is still current, which requirements a per-student override changed, and a link to the attempt report. It never returns images, ID scans, screenshots, names read from an ID, AI review text, reviewer notes or override justifications.
- It pages on (`quiz_attempts.timemodified`, id) and also accepts up to 500 attempt ids, so the SIS can re-read attempts whose review is still open.
- An attempt is exported when proctoring recorded something for it (captures, browser events or a hold), not when its quiz requires proctoring today, so changing the quiz setting later neither adds earlier unproctored attempts nor drops proctored ones. Capture counts include only captures with an image.
- Off by default. Requires the new site setting **Share proctoring summaries with the SIS** (`sisexportenabled`, Reports section, site administrators only) and the new system capability `quizaccess/proctoring:exportsummaries`, which no archetype holds. Where the SIS connector plugin (`local_completionhistory`) is installed, the function joins its "Completion History SIS" service automatically.

# v1.11.10 — 2026-10-06
- **Desktop captures now cover the time a student is away from the quiz (CPIT-471).** Leaving the quiz used to give at most one desktop frame per leave, so six minutes in another app could produce one capture or none. Now, while the student is away (another tab, window or app), the shared screen is captured every 15 seconds, up to 10 times per absence. Two new settings control this: "Seconds between desktop captures while away" (5 to 120) and "Desktop captures per absence" (0 to 30; 0 turns it off). Each capture is logged as "Desktop capture while away from the quiz". It is linked to the absence's leave events by a shared key, and adds no points. Browsers slow timers in hidden tabs, so the real interval can be longer.
- The capture taken after leaving (1.11.x) is now attempted even when the leave event itself had no frame. That case used to leave the absence with nothing.
- **Fresh frames for AI-tool and wrong-screen events.** These used the screen-monitor window's cached frame, which could be seconds old. They now ask for a frame taken at the event: no older than 2 seconds, or none.
- **A missing capture says why.** When an event should carry a desktop capture but has none, the event records the reason, and the report shows it in words. The reasons are: the screen-monitor window was closed, the screen share had stopped, no recent frame was available, or the image could not be saved. A failed save used to be silent.
- **The report shows the coverage.** "Desktop captures: N (away periods covered: X of Y)" appears next to the score. It is hidden when desktop capture was off for the attempt.
- The privacy checklist now says that desktop captures are also taken while the student is away, and can include personal content on their screen. Retention follows the existing desktop capture rules; see CPIT-472.

# v1.11.9 — 2026-10-06
- **No-face pauses no longer stop after a few times (CPIT-470).** There was never a pause limit. If one face-detection call in the browser never finished, its "checking" flag stayed set and no further checks ran, so the quiz stopped pausing. Webcam captures could stall the same way. Every detection call (the no-face pause, the webcam capture's face check, multiple faces and phones) now gives up after 5 seconds, so the next check always runs. A capture whose face check failed or timed out is stored as not checked rather than as "no face", and a failed or timed-out pause check no longer counts towards pausing the quiz, so a slow device cannot leave the student paused for good.
- **Every pause is logged.** When the quiz pauses because no face is in view, a "Quiz paused: no face in view" event is logged with the webcam frame. When it ends, a "Quiz pause ended" event records how long it lasted and why it ended. A pause still running when the student leaves the page ends there. The report shows how many times the quiz was paused and the total time, next to the score, because the capped "no face" points could not show repeated behaviour. These events are informational and add no points.
- **The grace period after the attempt starts now runs once per attempt.** It used to restart on every quiz page, so short questions could keep the check inside it.
- If AI review of event images is on, a pause's webcam frame gets a webcam-specific prompt. The privacy checklist lists the pause logging when the no-face pause is on, and the setting's description no longer says no images leave the browser.
- Whether the exam should keep pausing, or warn and continue, is a policy decision for Student Affairs. It keeps pausing for as long as the face is not in view.
- The verification-service README records the dev Lambda deployments of 10/02 (version 2) and 10/06 (version 3, CPIT-469).

# v1.11.8 — 2026-10-06
- **"No face" no longer flags students who did not move (CPIT-469).** A single missed capture used to count. Each one is decided from one small webcam frame, which low light, glare or a turned head can miss. Now "No face visible" adds points only for a sustained absence:
  - it takes a run of webcam captures in a row with no face, 3 by default (new setting "Webcam captures in a row without a face before No face counts", 2 to 10), lasting at least 10 seconds;
  - each run is one event, however long it lasted;
  - misses found by the browser and misses found by the face-match service count the same way.
  This changes scores: attempts whose "no face" points came from scattered single misses lose them.
- **The face-detection sensitivity setting now works.** The browser called face-api without options, so face-api's built-in minimum confidence of 0.5 applied, and "Face blur detection confidence" (0.30 by default) had no effect below 0.5. It now applies to the blur check and to each webcam capture's face check. The precheck keeps the default, because it judges whether a photo is good enough to keep as the reference.
- **A capture nobody checked is no longer a "no face".** Without the face model (face matching not done by TaView's service and the no-face blur off), every capture was stored as "no face found". It is now stored as not checked (`facefound` 2). It never counts as a miss, and with a face-match service that compares whole frames it is still compared.
- **No face in the webcam image is no longer a face mismatch.** The face-match service reported a webcam image without a face as "does not match", and Moodle stored it as a 35-point mismatch. When the reference photo has a face, the service now returns `reason: no_face_in_capture`, and Moodle stores a "no face" capture (`awsflag` 3) instead.
- **Moodle's face-match threshold now decides.** The service compared against its own fixed 80 and returned no score for a non-match, so Moodle's `threshold` setting (68 by default) never applied: scores from 68 to 79 came back as 0, a mismatch. The service now returns the similarity of a non-match too, and Moodle compares it with its own threshold. With an older service nothing changes. A score equal to the threshold is a match everywhere, the precheck included; the precheck used to need a score above it.
- The "face not found" notice on the attempt page now appears after two missed captures in a row, not on every single miss.
- During the attempt, an off-centre face still passes by design. Centring is checked only in the precheck. Strict framing during the exam would penalise normal movement, students with disabilities, small screens and poor lighting.
- The face-match service change is in `tools/verification_service` and must be deployed separately. Until it is, the plugin changes still apply.

# v1.11.7 — 2026-10-06
- **Multiple faces in the webcam are now detected (CPIT-468).** The "Multiple faces visible" factor was scored but nothing ever produced it. The webcam capture kept only the first face it found, and the only face count was in the precheck. With the new setting **"Detect multiple faces in the webcam"** on, the browser counts the faces in the webcam every four seconds, using the face model TaView already loads.
  - Only confident faces at least a minimum share of the frame height count. The share is a new setting, 10% by default, so photos, posters and televisions in the background are ignored.
  - An event is logged only when a second face stays in view across three checks in a row, about eight seconds, so a walk-past is not flagged. The webcam frame is attached as the evidence. After an event there is a 90-second pause.
- The factor keeps its points (30, cap 30), but it is **review-only**. It can put an attempt on hold, but when risk review is set to fail attempts automatically, an attempt is failed only if the rest of its evidence reaches the threshold on its own. Otherwise it is held for a reviewer.
- The setting is off by default, like phone detection, so it can be piloted first. The capture loop is unchanged when the face model is loaded only for this check: no face crop and no "face not found" notice.
- The report treats it like phone detection. It reads as checked only when the browser reports that the face count started; otherwise it is listed as not monitored. On the risk factor settings page, the factor is no longer labelled "Not available".
- The browser reports that the face count started only after its first successful check of a webcam frame, so a loaded model with no camera still reads as not monitored. Phone detection now reports the same way. Before, it reported as soon as its model loaded.
- When AI review of desktop events is on, a multiple-face frame is reviewed with a webcam-specific prompt (is a second person present and helping?), not the desktop-screenshot prompt.
- With the setting on, the students' privacy checklist lists the face count and the stored frame. On a site set to fail attempts automatically, the reports page no longer says nothing can wait for review, since a multiple-face attempt can now be held.
- Not included: a second-face count from the face-match service. That service compares only the periodic captures, 30 seconds apart, so it could not tell a walk-past from someone sitting in view. With its current settings, it would also never report an unmatched face.

# v1.11.6 — 2026-10-06
- **The report no longer shows a clean result for a check that never ran (CPIT-467).** Every factor with no evidence used to be listed as passed: "Single face throughout", "No audio activity detected", "One monitor detected", "Identity matched the reference photo". That happened whether or not anything had checked it. A factor now reads as passed only when its check demonstrably ran during that attempt. Otherwise it is listed under "Not monitored for this attempt", with the reason:
  - nothing in TaView detects it yet (multiple faces, audio);
  - it was switched off;
  - the browser cannot report it (monitor count outside Chrome and Edge);
  - the browser sent no proctoring data;
  - phone detection was on, but its model never loaded in the browser (the browser now reports when the detector starts);
  - no capture was compared with the reference photo or checked for a face;
  - the attempt predates this release.
  Scores do not change.
- The attempt's first page load now records which in-browser monitors it ran, alongside the existing monitoring snapshot, together with the browser (name and major version) and operating system. Nothing else from the user agent is kept. The report shows the browser and OS next to the student's name.
- **The "AI tool captured on screen" finding shows its screenshot.** The images were filed under the plain AI-tool factor, so the card said "the image is the deciding evidence" and showed no image. "The image is the deciding evidence" now appears only when an image is attached. Otherwise, the card says no image was captured. The same applies to phone detection.
- The descriptions of the monitor-count and F12 factors now state what those checks cannot see. Mirrored displays, a closed lid, remote desktops and virtual machines all count as one display, and only an F12 key press is seen.
- On the risk factor settings page, multiple faces and audio are labelled "Not available". Their settings are kept. The speed factor's help now describes the per-question pace it actually uses, instead of a comparison with classmates.

# v1.11.5 — 2026-10-06
- **Critical holds no longer auto-release unreviewed by default (CPIT-465).** The auto-release ceiling shipped as 101, which with the score cap on means "off", so every hold, Critical ones included, was released automatically when its 7-day review window ended. The shipped default is now 80, the default start of the Critical band, so a Critical hold waits for a reviewer. Lower holds are still released at the end of their window. With nothing configured, the ceiling follows the site's Critical band. The upgrade moves a site still on the shipped 101 to the start of its Critical band; a ceiling an administrator chose is left alone.
- **The daily report warns before a hold is released unreviewed.** Holds that will auto-release within 48 hours are counted in the summary, listed first, and marked with their release time.
- **The held-certificates dashboard shows the review backlog.** Above the list it shows how many holds are awaiting review by band (Critical, High, lower) and when the oldest was opened. A warning appears when any will be released automatically within 48 hours.

# v1.11.4 — 2026-10-06
- **An abandoned precheck no longer leaves a "report" and photos behind (CPIT-464).** A precheck face capture is stored before any attempt exists. Nothing ever attached it to the attempt or deleted it, so a student who stopped at the photo step kept a report row with their webcam photo and face crop for good. The per-quiz report could even show, and score, an abandoned precheck in place of the student's real attempt, because it picked each student's newest row.
- The capture that passes the precheck is now remembered in the session. When the student starts the attempt within ten minutes, it becomes part of that attempt's evidence, the way an ID check already is.
- A new hourly task queues every precheck capture still without an attempt a day later for the image deletion task. That task removes its picture, face crop, face-match warning and queued face-match job. The task clears the existing backlog the same way, so no separate cleanup is needed.
- A first-time student's self-registered reference photo is saved during the precheck. It is now removed if no proctored attempt follows within a day, so the student's next precheck registers a new one. Staff-uploaded photos are never removed. Only photos registered after this release are considered, because an older photo may belong to attempts that have since been deleted.
- The per-quiz report lists real attempts only.
- The default privacy notice now says that the first clear photo is kept as the student's reference photo, and that photos from an unfinished check are deleted within a day. A site that has saved its own notice keeps it unchanged; update it under the proctoring settings.

# v1.11.3 — 2026-10-06
- **A risk hold now actually holds the grade and the certificate (CPIT-463).** A hold used to push a zero to the gradebook once, when the attempt was submitted. Two things undid it. Any later quiz regrade, grade recompute or new attempt wrote the real grade straight back, while the hold row, and the report, still said "grade/certificate held". And a zero still counts as complete for a quiz whose completion is "receive a grade", so a certificate restricted on that completion was issued anyway. While a hold is active, the student's gradebook grade for the quiz is now empty and locked. An empty grade fails every grade- and completion-based restriction (minimum grade, passing grade, receive a grade, must be complete), and Moodle does not let a regrade or recompute change a locked grade.
- **A confirmed or automatically failed attempt stays at zero.** The quiz is regraded with that attempt scored as zero, using the quiz's own grading method. A full quiz regrade, which rebuilds each attempt's mark from its answers, can no longer bring back the voided mark. A later honest attempt still counts.
- Every grade change to a held student's quiz re-applies the hold, so the gradebook cannot drift from the holds, even if a teacher unlocks the grade by hand.
- Releasing a hold unlocks the grade, restores it from the quiz, and removes the "Proctoring review required" gradebook feedback, which used to stay behind after release. Another hold on the same quiz still applies.
- **The report flags certificates that went out anyway.** An attempt that is held or confirmed, but whose student was issued a course certificate after the attempt started, now shows "Certificate issued despite the hold - revoke it". It also stays on the held-certificates dashboard, with the Release and Confirm actions. This covers certificates issued before this release, and any certificate whose restriction does not depend on the quiz at all. Those have to be revoked by hand.
- A failure while processing a submission's risk review, or while applying a hold, now goes to the PHP error log as well as debugging, which is not shown on production.
- The upgrade adds two indexes to the holds table and queues a one-off task that re-applies every existing active, confirmed and automatically failed hold.

# v1.11.2 — 2026-10-02
- **A camera that is on but sending a black picture now says so (CPIT-452).** A camera blocked by a privacy shutter, a camera-off key, the operating system's camera privacy setting, or another app holding it still delivers video frames. They are just black. The device-readiness camera test passed it because frames arrived. The precheck face check then failed it with "Make sure your face is centered, well lit, and in focus", which sends the student to fix their lighting. Both now detect a near-uniform black feed and tell the student to check the shutter or key, the privacy setting, and other apps. The readiness test watches for up to 3 seconds and passes on the first non-black frame, so a camera that opens dark while its exposure settles is not failed, and a dim but real picture has enough contrast to pass.
- **A reference photo with no face in it no longer looks like a face mismatch (CPIT-453).** A student's first clear capture becomes their reference photo. One saved before the full-face framing check added in 1.6.11 (May 2026) could have most of the face out of frame. Rekognition cannot find a face in such a photo, and the verification service reported that as "Face does not match", so the student failed every face check until staff deleted the photo by hand. The service now tells the two apart and returns `reason: reference_no_face`. Moodle records those captures as "Reference photo unusable" (`awsflag` 4). They are not counted as mismatches and add no risk points or face-mismatch warnings.
- New setting **"Let students replace an unusable reference photo"**, on by default. When the service finds no face in a student's self-registered reference photo during the precheck, the photo is cleared, and the student's next capture saves a new one under the same checks as a first registration. A photo with no face identifies nobody, and the face-match service decides this, never the browser. Staff-uploaded photos are never cleared. With the setting off, the photo is kept and the student is told to contact support. The upgrade turns the setting on only where nothing is stored yet.
- The verification service change is in `tools/verification_service` and has to be deployed separately. Until it is, the plugin behaves exactly as before, because the old service never sends the new reason.

# v1.11.1 — 2026-10-02
- **Fixed "Select your entire screen" for every Firefox user who did share their entire screen (CPIT-456).** The screen-share check accepted a share only when the browser reported `displaySurface: 'monitor'`, and Firefox does not report `displaySurface` at all — nor any equivalent. So an entire-screen share in Firefox was always treated as a window. When the browser reports no surface, the share is now judged by its size: one at least as large as the physical screen (`screen.width` × `devicePixelRatio`, which Firefox keeps constant across page zoom, less a pixel or two of rounding; a desktop spanning several monitors is larger still) is the entire screen, and anything smaller — including a maximised window, which is short by the panel or taskbar — is still rejected. A window sized exactly to a screen with no panel cannot be told apart by size and is accepted. Browsers that do report the surface are unaffected. Applies to the screen monitor helper window, the Start attempt checklist, the in-quiz re-share prompt and the device-readiness page.
- **The Student Handbook link below the honesty statement now goes to https://saylor.org/handbook (CPIT-459)** instead of a Google Doc students could not open. The upgrade replaces the stored URL only where it is still the old default, so a site with its own URL, or with the link cleared, keeps its choice.

# v1.11.0 — 2026-09-30
- Add a separate device-readiness page before timed attempts: local camera, microphone and whole-screen checks, a small synthetic connection check, and cached provider-reachability diagnostics without uploading student images.
- Add bounded, memory-only evidence upload recovery and attempt reports showing received-evidence gaps and delayed uploads. Routine screen coverage is an explicit opt-in; neutral captures do not add risk points or enter AI review.
- Add configurable ID-check expiry, verification for every new attempt, and rechecks after profile-name or identity-policy changes. Defaults preserve existing reuse; fresh checks are bound to the student and quiz, consumed at preflight and linked to the created attempt.
- Add an upgrade for verification fingerprints, capture timestamps and duplicate-request protection; ship rebuilt browser modules. See FEATURE_RELEASE_NOTES.md for defaults, validation and rollout instructions.
- Enforce preflight checks on direct quiz starts and web services. Require a fresh server-recorded face check, and enforce the same per-student requirements shown in the preflight form.
- Bind report actions and override changes to their actual quiz/course permissions; keep browser captures separate from staff reference images.
- Remove unsafe HTML insertion in image viewers and validate image formats and identity-provider responses more strictly.
- Require HTTPS and verified TLS for evidence providers, pin validated destinations, and reject additional private/reserved address forms.
- Complete privacy discovery, export, and deletion for sensitive records and overrides.
- Keep webcam image processing from closing the caller's output buffer, and use Moodle's supported external API classes.
- Add security and feature regression tests and run the JavaScript regressions in CI. See SECURITY_AUDIT.md for findings and FEATURE_IMPROVEMENTS.md for the remaining optional choices.
- Version the optional verification service under `tools/verification_service`, including authenticated Lambda readiness probes and offline security tests. Run Moodle tests with the configuration generated for each supported Moodle/PHPUnit version.

# v1.10.5
- **Fixed "Invalid response value detected" when a student opens a proctored quiz in the Moodle app.** The app loads the quiz's access rules through `mod_quiz_get_quiz_access_information`, which declares each rule description as plain text and rejects the whole response if cleaning would change any of them. The proctoring description carried HTML — the `<strong>` in the webcam notice, plus the Pictures report button for staff — so the call failed every time the quiz was opened, and the student only reached the quiz page by dismissing the error. Web service and AJAX requests now get the notice as plain text without the button; the quiz view page in a browser is unchanged. With the call succeeding, the app can show its own notice that this quiz's access rules are not supported in the app and offer to open it in the browser, which is where a proctored attempt has to happen anyway.

# v1.10.4
- **Sharper ID document captures on phones and high-resolution webcams.** The still photo taken through the camera's photo pipeline was requested with no settings, so most devices returned it at the video stream's resolution and the photo pipeline bought nothing. The capture now asks the camera for its largest still (capped at a 4096-pixel long edge, so a 50 MP phone sensor cannot exhaust the tab's memory) and falls back to the default photo, then to a video frame, when the camera refuses. Only Chrome and Edge expose the photo pipeline; Firefox and Safari keep grabbing a video frame.
- The cropped ID image was then scaled down to at most 1920 pixels wide, which threw away the detail a larger still provides. The cap is now 2560 pixels: fine print on a card stays legible for OCR well past 1920, and a cropped JPEG at that width stays comfortably inside the 8 MB the server accepts. Neither change helps a 720p or 1080p laptop webcam, where the sensor is the limit and holding the card closer to the camera is what improves the read.

# v1.10.3
- **A dead login session behind the quiz tab now says so, once, instead of raising a permissions modal every 30 seconds.** When the Moodle session changes mid-attempt — it expires, or the student signs out or switches accounts in another tab — a site with guest auto-login quietly turns the quiz tab into the guest user, who holds no proctoring capability. Every periodic webcam upload then failed with a raw "Sorry, but you do not currently have permissions to do that (Proctoring send webcam photo)" modal, repeating on each capture, telling the student nothing they could act on. Authentication failures on the camshot, desktop-frame and event uploads are now recognised and produce one persistent red banner: monitoring has stopped recording, do not close the exam, log in again in a new tab, then reload. Genuine service faults still surface as before.
- The silent event logger also raises that banner on an authentication failure — staying silent there meant a student could sit an entire exam where nothing was being recorded and never know.

# v1.10.2
- **Fixed "Access denied" on the Proctoring settings page for everyone, site administrators included.** Introduced in 1.8.0 alongside the new settings capability: the page's required capability was assigned as a bare string. `admin_settingpage`'s constructor wraps a string in an array for you, but assigning the property directly skips that, and `check_access()` iterates the property — so it looped over a string, matched nothing, and refused every user. It now holds an array of both `moodle/site:config` and the plugin capability, which is also more robust than picking one of them: `check_access()` grants on any match, so it no longer depends on which user the admin tree happened to be built for. The other proctoring pages were unaffected, because they pass the capability through a constructor that does the wrapping.
- The access tests now build the admin tree and assert the page grants a site administrator and refuses everyone else. The existing tests only exercised the helper the *other* pages use, which is why a page that refused everybody shipped green.
- **Known limitation, found while adding those tests:** core builds the module settings tree only for users holding `moodle/site:config`, so `mod/quiz/settings.php` — and therefore this plugin's `settings.php` — is never included for a manager. The settings page is not in a capability holder's admin tree at all, and no required capability on the page can change that, because the code that sets it never runs for them. The `manageadminsettings` capability added in 1.8.0 still governs every surface that checks it directly; reaching this particular page as a non-site-admin needs a different approach and is not yet solved.

# v1.10.1
- **Fixed step 7 of the Start attempt checklist rendering on top of its own label.** The monitor step wrote the full sentence "Disconnect or disable extra monitors before starting the quiz." into the small status pill beside the step name — a pill sized for the word "Pending" — and a rule specific to that step let the sentence wrap instead of overflow, so it wrapped across "Use one monitor" in red capitals. The pill now carries only the short status ("Pending", "Complete", "Action needed"); the explanation was already being shown in the step body, where every other step puts it. The pill is also capped to one line, so no future caller can put a paragraph in the rail.
- **The Cancel button now sits beside the start button in the card footer** on desktop, to the right of "Complete precheck first", instead of being stranded below the card as an unstyled default button. Moodle groups Cancel with the submit button, but only themes that keep that grouping brought it along when the footer was assembled; it is now placed explicitly, which works either way. It stays inside the form, so it still cancels. On narrow screens the start button still stretches with Cancel beside it.
- **The screen monitor helper window no longer steals focus when it is already open.** Answering the share prompt re-attaches to the existing helper, and the re-attach called focus() unconditionally — pulling the helper in front of the exam every time, which reads as the quiz losing focus. Focus is now taken only when the window is genuinely created, which is the one time the student needs to see it. The helper does not need focus to keep working: it answers status requests through message handlers, which browsers do not throttle in background windows.

# v1.10.0
A name mismatch no longer fails an ID check. It is still read, scored, stored and shown — it just stops deciding who sits an exam.

- Student Affairs confirmed that a certificate here does not need a name backed by a government document. That was the name check's last remaining purpose: identity is the face match's job — the photo on the document has to match the person at the camera, which is what stops someone using another person's card — and a name score whose ceiling is set by how well a webcam read a piece of plastic should not decide who takes an exam.
- New setting **"A name mismatch can fail the attempt"**, off by default. With it off, a name shortfall is recorded as advisory: the report shows the score, the text read off the document, and both images, and the attempt passes. Ticking it restores a blocking name gate, where the strong-face carry from 1.9.0 still applies.
- **"Off" is not the same as unticking "Check the name on the ID", and the difference is a trap.** Switching the check off makes the verification provider skip text recognition entirely and answer with a name score of **100 and an empty name** — so the report would show a perfect match that was never measured. Advisory keeps the measurement and drops only the consequence, which is why it is a separate setting rather than a reuse of the existing toggle.
- The report is now honest about an unread name: where the stored result carries a score of 100 with no name text — the signature of a check that never ran — it shows "Not checked" instead of a score, and says why. A genuine 100 always carries the name it matched, which is what distinguishes the two.
- The per-student report distinguishes the two ways a weak name can survive: *carried* by a strong face match (blocking mode) and *advisory* (no consequence configured). A reviewer seeing "Verified, name 57" is told which.
- Four new tests cover advisory mode, including that a failing face still fails, that a matching name is not flagged advisory, and that the shipped default is advisory rather than blocking.

# v1.9.1
Restores a green CI run. No behaviour changes.

- **The PHPUnit suites had been failing since 1.8.0**, and the first cause hid the others: the ID verification payload test loaded the web service class, which requires Moodle's `lib/externallib.php`, which calls `require_phpunit_isolation()` - so every run died with a fatal before a single test executed. The payload budgeting is pure byte and image work with no dependency on the web service layer, so it moved to `local\id_verification_payload` and the test calls it directly, with no reflection and no isolation. This mirrors how the verdict logic in `local\id_verification_decision` is already arranged.
- Two test expectations had gone stale against deliberate 1.8.0 behaviour changes. The attempts-report date test asserted the bare grades-report format, but staff dates are now rendered in Eastern with the zone named. The risk-ceiling test hardcoded a bound of 101, which is only the bound while the score cap is on - and the cap now ships off, making the real bound the sum of the enabled factor caps plus one.
- The risk-ceiling "default" test was additionally asserting a branch that is never reached: `settings.php` ships `riskreviewceiling` with a default of 101 and installing the plugin stores it, so the unset-config path never ran and the test was passing by reading that stored default back. It now clears the setting first, and checks the sentinel against both score-cap states.
- CI now runs 193 tests (up from 173) across Moodle 4.05, 5.02 and 5.03 on PHP 8.1 to 8.4 with PostgreSQL, MySQL and MariaDB.

# v1.9.0
A strong face match now carries a weak name read, so ID verification stops blocking students it has already identified.

- **The two ID checks were gated independently**, each having to clear 80 out of 100, with either one falling short failing the attempt. That reads as two safeguards and behaves as one liability, because the checks do not measure comparable things. The face score is the identity control: the photo on the document has to match the person at the camera, which is what stops a student using someone else's card. The name score is a corroboration whose ceiling is set by how well a webcam can read text off a piece of plastic.
- On the recorded attempts, the name check was the only thing rejecting legitimate students. Three attempts by one student matched her face at 94, 96 and 98 while the OCR read `RICE` (correct but partial), `4 1 LINDSAP INC` (her name mixed with card furniture) and `LINDSAS HOWARD X` (a misread of her own name). Not one failure was a name that disagreed — they were all failures to read the card. A fourth attempt read `SIGNATURE OF THE HOLDER`, a caption printed on the licence.
- So the verdict is now: **pass when the face match is strong and the name is at least plausible**, even though the name fell short of its own threshold. Defaults are a face score of 90 (against a threshold of 80) and a name floor of 45. A face match that merely cleared its own threshold does not qualify — the rule exists because overwhelming face evidence makes a poor read irrelevant, and 85 is not overwhelming. A weak face match still faces the full name gate, so the name check keeps its force exactly where the identity evidence is thin, which is the only place it was doing work.
- Lowering the name threshold was the obvious alternative and does not work: on these scores it would have to drop to 50 to admit them, and at 50 the margin over a meaningless read (41) is nine points. That is a coincidence, not a safeguard, and it loosens the check for genuine mismatches at the same time.
- Three new settings under ID verification: **Let a strong face match carry a weak name read** (on by default — this is a behaviour change on upgrade; untick it to restore independent gates), **Face score that can carry a weak name read** (90), and **Minimum name score when the face match is strong** (45). The last two are clamped so no combination is incoherent: the carry bar can never sit below the face threshold, and the floor can never sit above the name threshold.
- **The verdict now lives in one place** (`local\id_verification_decision`). The web service that recorded the attempt and the message that explained it to the student each derived pass/fail separately, so a student could be told the name check failed on an attempt the name check had not decided.
- The per-student report says when a pass was carried: a row reading "Verified, name 57" otherwise looks like something is broken. The note explains that the name read did not match on its own and points the reviewer at the images, which are on the same tab.
- The carry is also recorded in the developer debugging log, so a site can audit how often it fires.
- New `tests/id_verification_decision_test.php` covers the rule against the real recorded scores, both boundaries (an adequate-but-not-strong face, a name below the floor), and that switching the carry off restores the previous behaviour exactly.

# v1.8.1
Fixed ID verification failing permanently once a student captured a large ID photo.

- **The request was bigger than the endpoint accepts.** The plugin takes ID images up to 8 MB each, base64-encodes the front, back and live photo into one JSON body, and posts it to an endpoint that refuses anything over 6 MB — and refuses it before the function runs, so the rejection is instant and leaves no trace on the provider side. Nothing measured the assembled body. Every one of the 13 failures recorded on the dev site was over that limit and every one of the 9 checks that got a verdict was under it, with no exceptions either way; the provider logged a single invocation across the whole failure window.
- It read as permanent rather than intermittent because the oversized capture was re-sent on every retry, byte-identical. One student's back-of-ID capture came out at 8.2 MB — essentially the plugin's own ceiling — and eleven consecutive retries all failed the same way. Nothing the student could do would have helped.
- The body is now budgeted before it is sent: 5 MB, measured with the envelope included, with the transmitted copies of the images re-encoded to fit. **Only the transmitted copies** — the stored evidence keeps the resolution the camera produced.
- Reduction spends quality before it spends detail, because an ID document's legibility depends far more on its pixel dimensions than on its JPEG quality. On the real captures that were failing, quality alone was enough: a 12.7 MB body came down to 4.1 MB with every image still at its original dimensions (4000x3000 stayed 4000x3000). Dimensions are only reduced when quality alone cannot reach the budget, and never below 1400px on an ID document's long edge or 480px on the live photo.
- The allowance is taken from the largest images first (max-min fair), not shared out in proportion. A proportional cut would strip most of the quality out of the 990 KB selfie sitting next to an 8 MB document, and that selfie is the face matcher's only input; it is now left untouched while the document absorbs the reduction.
- A body that already fits is returned byte-identical, so captures that worked before this change are not re-encoded and lose nothing.
- **The HTTP status is no longer thrown away.** It was read and discarded, so every failure reached the student as "ID verification is unavailable. Please contact support." — including a size rejection, which is not a provider problem and is not the student's fault either. A 413 now gets its own message telling the student to retake the picture slightly further back, and the status and body size go to the debugging log so an administrator can tell a size rejection from a real outage without reading the provider's logs.
- If a body still will not fit after re-encoding, it is not sent at all: spending a student's time on a request that is certain to be refused, and then reporting the refusal as an outage, is worse than saying what is wrong.
- New `tests/id_verification_payload_test.php` covers the budgeting: a fitting body is untouched, an oversized one comes under budget, images stay decodable and above their floors, and a small image keeps its size when a large one is the problem.

# v1.8.0
The review dashboard now uses the review team's own vocabulary, and the report's event count agrees with the report.

Buckets, naming and flow (feedback v2, "Master Dashboard"):
- The four pulse cards are reordered and renamed to what the work actually is: **All attempts → Flagged attempts → Withheld certificates → Confirmed violations**. "Waiting for your review" became **Withheld certificates** (Student Affairs has not settled what reviewing means, so the old title promised a process that does not exist yet), "Escalated cases" became **Confirmed violations** (they are closed cases, not cases waiting on someone else), and the Clean card is replaced by **Flagged attempts** — a bucket with something in it to read is worth a card, a bucket with nothing to do is not. Clean keeps its view pill, so no row became unreachable. Row statuses follow: "Needs review" now reads "Certificate withheld" and "Escalated" reads "Violation confirmed".
- New collapsed "How an attempt gets here, and what to do with it" explainer above the queue, stating the whole lifecycle in one screen: score → hold → withheld certificate → released (Reviewed) or confirmed (Confirmed violations), with Flagged for signals that never opened a hold and Clean for nothing detected. It answers "What is the intended flow here?" and "After I have reviewed a report, what do I do with it?" where those questions get asked, instead of in a reply thread.
- The explainer also links the **Held certificates** tab and says how it relates: the same withheld attempts, one row per certificate. The two names described one population and nothing said so.
- The "Min. detected events" filter now says what it counts (suspicious browser events plus face mismatches, recovery events excluded) and names its two surprises: the period filter applies to the events, so an attempt can read Clean at "Last 7 days" and Flagged at "All time"; and a minimum of 1 or more necessarily makes the Clean count zero.

The per-quiz proctoring report:
- **Fixed the suspicious-activity count.** It totalled every stored event row, including recovery and informational events, so an attempt with four findings reported "724 suspicious activities" — a number that could not be reconciled with anything on the page. The column is now **Findings**: the scored findings the report body shows (minus any dismissed as false positives), with the suspicious-event total behind them ("from 187 suspicious events") and the full explanation on hover. Suspicious events are counted the same way the site-wide dashboard counts them.
- New **Exam score** and **Account age** columns, and a per-row **View attempt** link into the student's own quiz attempt — the three things a reviewer previously had to open the grade report and the profile to find.
- "Time taken" is now **Duration**, matching the grade report.
- Sortable **Email address** column, and **Surname / First name** sort separately in the name column, as on the grade report — reviewers switch between the two to spot duplicate accounts. Exam score and Account age sort too.
- The speed finding now states its own threshold: "Completed in 8 mins — about 9 secs per question across 50 questions, against a configured minimum of 15 secs per question." The factor was named "Unusually fast completion" and never said whether that meant a percentile or a clock; it is now "Faster than the minimum pace".

Manage overrides and the ID exception queue:
- Student names and Moodle IDs link to the profile, and identity is split into **Student / Email address / ID** columns instead of one "name · email" cell, matching other Moodle participant tables. Applied to the pending-requests table, the active-overrides table, and the site-wide ID exceptions queue.
- The required **Justification** is now a column on the active-overrides table. It was captured on create and edit, written to the database, and then only discoverable through the audit trail.

Dates:
- Every date the plugin shows staff now goes through one helper: core's quiz-report format (so the proctoring reports and the Grades report do not need translating between each other) in Eastern time with the zone named. Request and expiry times previously fell back to the server timezone whenever the reader had no timezone on their profile, which is how they came to read as Central; a bare wall-clock time with no zone could not be checked by whoever read it next. This is the same decision the exception emails already made, and they now share the constant.

Held certificates:
- New **Attempt finished** and **Email address** columns. "Held since" is when the hold opened, which is a different moment from the submission, and a table with one unlabelled date invites the question of which one it is — both are now named in the intro line.

Scoring:
- **The risk score is no longer capped at 100**, on new installs and on upgrade. The 100 boundary is a presentation choice, not a measurement; while the scoring model is still being evaluated the raw total is the useful number, and clamping it makes an attempt that scored 240 indistinguishable from one that scored 100. Reports keep the "score/100" label, so a display such as 135/100 is expected. Sites that want the cap back tick "Cap attempt risk score at 100" on the Risk factor scoring page.
- "Voices or sounds detected" now says what it is: a loudness threshold, not speech recognition. It cannot tell a person talking from a television or a passing siren, nothing is recorded or transcribed, and a student reading questions aloud to themselves will trigger it. Read it as "something was audible", not as evidence of what was said.

Collaboration (feedback v2, "Collaboration"):
- **Reviewer notes.** New staff-only notes on a proctored attempt, in a new `quizaccess_proctoring_notes` table: add a note on the report, see who wrote each one and when, delete your own (deleting a colleague's additionally needs the override capability). Reviewing an attempt means reading evidence and reaching a judgement, and the judgement was the only part that survived - a sign-off records that somebody looked, never what they concluded, so the next reviewer repeated the reading. Notes are never rendered on any student-facing surface. The site-wide list shows a "2 reviewer notes" line on the row, so a reviewer can see there is context to read before opening anything.
- **Review state on the report.** The per-student report now says whether anyone has recorded a review of the attempt, names them and the date if so, and offers the same "Mark reviewed - no concern" sign-off (and its undo) that the site-wide list offers. Previously the sign-off existed only on the list, so a reviewer opening a report could not tell whether a colleague had been there first.
- Notes are covered by the privacy provider the way the reviewer-verdict table is: exported to the student they are about and to their author, deleted outright when that student's module data is deleted, and anonymised by author when the author's is.

The report, the exam page and setup:
- **ID verification evidence is now on the report.** The captured ID document (and its back, when required), the live photo it was compared against, the face and name match scores, the name read off the document, how it was matched to the profile, and when the check ran. All of it has been captured and stored since 1.2.x and displayed nowhere, so the one piece of evidence tying an attempt to a government document was invisible to the person deciding whether to trust it. Shown on the Webcam captures tab to the roles that can already see webcam captures; the images are deleted by the same retention task that deletes those.
- **The in-exam warning banner is docked to the viewport.** It was `position: sticky` inside the content region, which cannot work: sticky and fixed both resolve against the nearest transformed ancestor, and themes routinely put a transform on a page wrapper — which pins the banner to the top of the document rather than the top of the viewport. Students mid-exam are never scrolled to the top of the page, so a banner they have to scroll up to find is a banner they never see.
- The course index drawer is collapsed for a proctored attempt. It is a row of links out of the exam, and it squeezes the question area on smaller screens. Only the opening state is touched — a student can still open it, and the preference is left alone so it reopens outside the exam.
- **The empty "Time limit" heading in the setup window is gone.** Hiding `quizaccess_timelimit`'s message row and its legend separately left the fieldset itself behind, which reads as a heading with nothing under it. The whole fieldset is now hidden — but only after establishing that the time-limit message was its only occupant, since a Moodle form header wraps every element up to the next header.
- **Fixed the pillarboxed camera preview.** The live face camera asked every camera for a portrait mode (960x1280); the cameras this runs on are built-in laptop cameras, which are landscape, so what came back was padded or rotated to fit. It now asks for 1280x720. The preview boxes also had a fixed shape while the camera picks its own, so `object-fit: contain` painted bars down the sides of any camera that disagreed: the ID box now takes its aspect ratio from the stream, and the live preview sizes itself from its own intrinsic ratio instead of being stretched into a fixed rectangle.
- **A device notice before setup starts.** Nothing told a student on a phone or tablet that a proctored exam needs a laptop or desktop — they found out at step 2, by failing it, with no explanation. Same for a machine with no reachable camera. Both now say so up front, and say the timer has not started. It is a notice, not a gate: touchscreen laptops are perfectly good exam machines, and a wrong guess must not be able to lock anybody out.
- **A student feedback link in the setup window**, behind a new (empty by default) "Student feedback form URL" setting. The course feedback survey only reaches students who finish a course, which excludes exactly the students worth hearing from: the ones who abandoned setup or could not make the technology work. Setup is the only surface those students ever reach. The course id, exam id and clicked-from surface ride along as query parameters so a response can be traced to an exam without asking the student; no personal data is sent.

Also in this release, the work previously listed as unreleased:

Desktop capture no longer fails students for looking away from their own screen.
- The "Desktop capture required" gate could refuse a perfectly correct entire-screen share and never let the student past. The screen check marker was sampled once, the instant the share was granted, and a miss both stopped the stream and put the gate back up — but at that moment the marker is routinely covered by something the student did not put there: the browser's own share picker closing, its "you are sharing your screen" bubble, a notification, the Dock, or another application that the desktop brings forward as the grant completes.
- The marker check now tolerates that. The share is accepted the moment the marker appears, and only faulted once the marker has been missing for a full 30 seconds — the same grace the persistent helper window already applied. A fault no longer stops the stream either, so a student who brings the quiz window back to the front recovers without being prompted to share again, and repeated misses are logged once per grace period instead of on every check. The same one-sample check in the Start attempt precheck now retries for up to 10 seconds.
- **The screen check marker is now an admin setting, off by default** ("Verify the shared screen shows the quiz"). It was previously forced on for every desktop attempt: the derivation OR-ed in the persistent helper window unconditionally, and that window is used for every desktop attempt in the default persistence mode, so no configuration could turn the marker off. Students still have to share an entire screen, and desktop evidence is still captured for violations; only the check identifying *which* screen was shared is affected. Where students may have more than one display, the multiple monitor policy is the better control. Sites that want the check keep it by ticking the setting.
- The marker detector's search window is now sized from the marker's actual footprint in the captured frame instead of a fixed 96x64 pixels. The marker's colour row is 186 CSS pixels wide, which lands as roughly 138 pixels of the analysed frame on a typical laptop screen — wider than the window — so detection depended on a window that clipped the outer two swatches and still scraped past a flat 18-sample floor. The floor now scales with the area a whole swatch covers, which is deliberately stricter: a wider window would otherwise make it easier for unrelated colourful desktop content to satisfy all three colours by coincidence.
- A desktop share that is granted but never delivers a video frame now reports that, instead of leaving the gate up with no message and no way forward.

Also:
- Students whose proctoring violation is confirmed by a reviewer now see an on-page notice on the quiz page, instead of the interim "Certificate review in progress" alert silently disappearing. The quiz page previously rendered notices only for the active-hold and automatic-failure states, so after a reviewer confirmed a violation the outcome reached the student only through the notification email and the gradebook feedback line. The new red alert ("Proctoring violation confirmed") names the risk score, the threshold, and both consequences — grade zero and certificate eligibility withheld. Gated by the existing "Show high-risk hold notice to students" setting, like the other two notices.
- New `quizaccess/proctoring:manageadminsettings` capability (system context, RISK_CONFIG, allowed for managers) lets a role administer the site-wide proctoring settings without `moodle/site:config`. It opens the settings page, the risk factor scoring page, Overall reports, and the users list (including the reference-photo upload and delete actions and the photos themselves). Credentials stay site-admin only: the Turnstile secret key, the custom AI API key, the ID verification API key, and the whole AI review section (provider, models, all three provider API keys) are still rendered only for `$hassiteconfig`, as are Review diagnostics, Cost estimate, and the site-wide "delete all images" button. The AI jump-to tab is dropped from the settings nav for capability holders so it can't scroll to a section that isn't there.

# v1.7.0
The "I can't provide a photo ID" flow is now self-service, asks the student why, and sends no automated mail.
- A no-ID request is now a short form rather than a bare click: a required "Why can't you provide a photo ID?" dropdown (never issued one / lost, stolen or damaged / expired and cannot renew / refugee, asylum seeker or displaced / held by an employer or authority / another reason), a required explanation in the student's own words, and an optional note on what documentation they can provide instead. Submit stays disabled until both required answers exist, and the web service refuses an empty request instead of filing it — a request carrying no information only buys a round of "so why don't you have an ID?".
- Staff read those answers where they work. The per-exam panel and a new site-wide queue both show the chosen reason with the student's explanation underneath, so the request can be judged without opening anything else.
- New "ID exceptions" tab on the site-wide Proctoring reports page: every pending request across all courses and exams in one table (student, course, exam, reason and explanation, requested date), with per-row Approve/Decline, checkboxes for batch decisions spanning several exams, and a link into each exam's Manage overrides page. Offered only to staff holding manageoverrides at system context, and every decision re-checks that capability on the target exam. Manage overrides itself remains per-exam and now links across to the queue.
- Both views and both routes go through one new `id_exception` service, so the per-exam panel and the site-wide tab cannot disagree about what is pending or behave differently when deciding. It also fixes a boundary case in the old pending logic: a student who re-requested in the same second a decision was recorded had their new request silently swallowed, because timestamps alone cannot order the two.
- The email draft is now built in the browser from the answers the student just gave, so the support ticket and the Moodle request say the same thing.

- Clicking it no longer emails anyone. It opens a triage prompt — "Which of these describes your situation?" — with three answers: *I can't get a usable picture of my ID* (six capture tips: get it out of the plastic sleeve, lay it flat on a dark surface, light behind you, fill the frame, let the camera focus, use a phone's back camera — then, only if the student says the tips did not help, what to email student support), *I have an ID but don't have it with me right now* (nothing to send: the attempt and its timer have not started, fetch it and come back), and *I don't have a photo ID* (the details student support needs to review an exception). Both escalation paths state the turnaround as "normally within 1-2 business days (Monday to Friday)" and say replies come to the email the student sends, rather than pointing them at their Moodle profile address.
- Because a first click now only asks a question, accidental clicks cost nobody an inbox item. This replaces the previous behavior, where one click emailed the contact address and sent the student a confirmation.
- The address is rendered as a `mailto:` link that opens a draft pre-filled with the student's name, account email, course, exam, and labelled blanks for their reason — nothing is sent until the student sends it, which the guidance says explicitly. The visible link text is the plain address, so it stays copyable when no mail client is configured.
- The two escalation answers still record a declaration, so the student appears under "Pending ID exception requests" on the quiz's Manage overrides page with the reason they gave ("Cannot capture a usable ID picture" / "Has no photo ID"; requests recorded before this release show "Not stated"). Staff keep one-click Approve/Decline there, and the student still gets the approval or decline email. The daily throttle is now per reason, so a student who first reported a capture problem can still declare they have no ID.
- Removed the staff "action needed" notification and the student "we received your request" confirmation, along with their strings and the now-unused `exemption_email::notify_staff_request()`, `notify_student_received()`, and `external_recipient()`. The only proctoring exception emails left are the ones a staff decision triggers.
- The ID exception contact address now defaults to contact@saylor.org (was empty), and its setting description explains that the plugin never writes to it. Sites with an address already configured keep it — update it in Site administration.
- The approval and decline emails now carry `Reply-To: "Student support" <contact@saylor.org>` (the configured ID exception contact address), so a student who just hits reply reaches a person instead of the site's noreply black hole. The From stays the site noreply address. Their footer changes to match — "replies go to student support" when a contact address is configured, and the old "please do not reply" only when there is genuinely nowhere to reply to.
- Every date these emails show a student is now rendered in Eastern time with the zone named ("25 July 2026, 1:20 PM EDT"), instead of falling back to the server timezone whenever a student has no timezone on their profile — which is what made request times read as Central. The approval and decline emails also name the request they answer, so a student with more than one pending exam can tell which is which.
- Risk-review hold notifications and the staff daily report carry the same Reply-To as the exception emails, since people reply to those too. All three now read one shared `support_contact` helper, so there is a single address to keep current: with none configured, Moodle's own Reply-To stands.
- Dropped the advice to check that the profile email address is accurate. It only ever appeared after a request had already gone out, when correcting the profile would change nothing: staff correspond through the address on the request itself, and nobody re-checks a profile for a later edit.

Also in this release:
- Rewrote the default pre-quiz honesty statement. It now names what is actually off-limits ("notes, books, websites, AI assistants, or help from another person unless the instructions for this exam explicitly allow them"), forbids copying, photographing, recording, or sharing questions and answers, and states the consequence students care about — a failing grade or the loss of certificate eligibility. Sites that customised the statement keep their own text.
- The honesty statement now links the Student Handbook below it ("Read the Student Handbook for the full academic integrity policy."), opening in a new tab so students do not lose their setup steps. The target is a new "Student handbook URL" admin setting, defaulted to Saylor's handbook academic integrity section; clearing it hides the link.
- The privacy notice's retention line and the risk-review student notice no longer read "day(s)": they use "days", with a separate singular string used only when an administrator sets the retention period or review window to exactly 1 day.
- Dropped the Spanish and Portuguese language packs. The plugin now ships English only; Moodle falls back to the English strings for any other site language.

# v1.6.4
- The per-attempt action button on the proctoring report is now labelled "View report" (with a report icon) instead of "View images", since it opens the full per-student report (summary, webcam captures, and suspicious activity), not just images. The Spanish and Portuguese translations were updated to match.
- Restored the version.php / install.xml version lockstep (install.xml had been left at 2026072107 while version.php advanced to 2026072120) and added the missing upgrade savepoint covering the 1.2.1–1.6.3 releases.

# v1.6.3
- Fixed the "Desktop capture required" prompt reappearing on every quiz page and the focus-loss churn it caused. Browsers throttle the hidden screen-share helper window's timers to as little as once a minute, so its marker check went stale, and status requests replied from that stale cache — every page navigation then looked like a wrong-screen share within seconds. The helper now runs a fresh marker check whenever the quiz page asks for status (message handlers are not throttled), and the marker grace window is extended to cover page-navigation gaps.
- Clicking "Share entire screen" no longer logs focus-loss violations against the student: the helper window (or the browser's share picker) taking focus at the plugin's own request suppresses focus-loss logging for 15 seconds.

# v1.6.2
- Browser-native AI side panels (Gemini in Chrome, Copilot in Edge) are now detected. The old check only fired when a student clicked an AI-named link inside the quiz page itself, so panels living in the browser's own UI were invisible to it. Opening one now triggers a "Possible AI tool interaction" event (with the usual desktop capture) via its geometry signature — the page viewport narrows sharply (220px+) while the window keeps its size and the zoom level stays constant, which filters out window resizes, snapping, and zooming. A panel already open when the attempt page loads is caught by the window-vs-viewport width gap at integer zoom levels. 90-second cooldown between detections.

# v1.6.1
- Exception emails now sign off as Saylor University with the postal address (1041 SE 17th Street, Suite 100, Fort Lauderdale, Florida 33316) in the footer, in both the HTML and plain-text parts.
- The Start attempt stepper no longer shows the quiz's own verbose "Time limit" heading and paragraph below the card — it duplicated the footer's compact "Time limit: N — cannot be paused" line. Only the core time-limit heading and message are hidden, and only when the compact line is present.

# v1.6.0
ID exception requests now have a full email lifecycle (Claude Design: "ID Exception Request Email").
- The staff notification is redesigned as a branded HTML email matching the approved design: Saylor logo header, accent card with a "Proctoring · Action needed" eyebrow, a details panel (student, course, exam, requested time), and a "Review on Manage overrides" button — with a plain-text alternative for text-only clients. All exception emails share this shell (new exemption_email class).
- Students now get emails at every stage: a confirmation when they submit ("Request received" — 24-48 hour review window, profile-email accuracy reminder), a green "Your ID exception was approved" email with a Go-to-the-exam button when staff approve, and a red-accented "not approved" email pointing them at the contact address when staff decline. Every email is localized to the recipient's language (en/es/pt_br).
- The Manage overrides page now shows a "Pending ID exception requests" panel listing students who asked for the waiver, with one-click Approve (creates the quiz-scoped ID verification override, emails the student) and Decline (emails the student) actions. Decisions are recorded as id_exemption_approved/declined audit events, and a request stays pending until a decision is made.

# v1.5.3
- The ID exception confirmation now sets expectations and catches stale contact details: "Your request has been sent to student support. They will review it within 24-48 hours and contact you with any questions. Once an exception is approved you can start the exam without ID verification. Make sure the email (student@example.com) in your profile is accurate." — with the student's actual profile email shown inline. Updated in English, Spanish, and Portuguese.

# v1.5.2
- The per-student overrides page is now discoverable: the quiz proctoring report header shows a "Manage overrides" button for users with the manage-overrides capability. Previously the page (where staff waive ID verification and other requirements per student — including granting the "I can't provide a photo ID" exceptions) was reachable only by typing its URL.

# v1.5.1
- Hidden the quiz page's "Back" button during proctored attempts. Moodle core renders a lone tertiary-navigation Back link (to the quiz view page) on every attempt page; on a proctored attempt it only walks students out of the exam mid-attempt — and fires focus-loss violations on the way. It is hidden on attempt and summary pages of proctored quizzes only; review pages and non-proctored quizzes keep it.

# v1.5.0
Redesigned the Start attempt precheck as a guided stepper (Claude Design: "Proctoring Setup Stepper").
- The precheck modal now lays out as a two-pane wizard: a "Setup checklist" rail on the left with a numbered dot per requirement (blue for the current step, green check when done, red outline when action is needed), and the active step filling the right pane under a "Step N of M" kicker. Only enabled requirements appear, and the modal widens to 1000px to give camera and screen-share steps room. Completed steps can be revisited by clicking them in the rail; future steps stay locked.
- The quiz's Start attempt / Cancel buttons move into a pinned footer inside the card, joined by a live "N of M complete" counter and a compact time-limit line ("Time limit: 2 hours — cannot be paused") when the quiz is timed. The Start button renders grey while locked and green once every step is complete.
- On phones the rail collapses into segmented progress bars under the header (grey pending, blue current, green done) and the footer stacks with a full-width start button.
- Implemented as a presentation-layer transform in startAttempt.js over the existing precheck markup and step machine — validation, gating, and every step's behavior are unchanged. New strings localized in English, Spanish, and Portuguese.

# v1.4.1
- Fixed "Blur quiz when multiple monitors are detected" overriding the multi-monitor detection mode. With the mode set to Log or Warn — explicit "allow extra monitors" policies — students were still blocked mid-attempt by the blur overlay ("Disconnect or disable extra monitors to continue the quiz"). The mode now wins: the blur enforcement only runs when the mode is Block (blocks at start and during the attempt) or Off (blur as the sole enforcement); in Log/Warn modes extra monitors are logged or warned about but never block the quiz. The setting description now documents this interplay.

# v1.4.0
- Sharper ID captures on capable cameras. The ID camera now asks for up to 3840x2160 (was 2560x1440); if the camera still hands out a low-resolution mode, the live track is asked to renegotiate before capture. The final capture now uses the ImageCapture takePhoto API when the browser supports it — a true still photo from the camera's photo pipeline, typically far sharper than a grabbed video frame — with the guide-window crop rescaled to the photo's resolution and a 3-second fallback to the old frame grab. Uniform near-black letterbox bars (from virtual cameras and mismatched driver modes) are trimmed off the capture before the blur check, so padded frames no longer shrink the usable ID image or sneak past quality gates.
- "I can't provide a photo ID" exception requests. A new site setting (ID exception contact email, under ID verification) enables a low-key link in the precheck's ID step for students who cannot obtain identity documents — refugees, displaced people, and others. Clicking it emails the configured contact (e.g. student affairs) with the student, course, exam, and a direct link to the quiz's Manage overrides page, where staff can waive the ID requirement for that student — the exception always stays a human decision; nothing is bypassed automatically. Requests are limited to one per student/exam/day, logged as an id_exemption_requested event for audit, and the student sees a clear confirmation. Localized in English, Spanish, and Portuguese.
- Simpler live-face step: removed the redundant "Start camera" button — Verify ID already starts the camera itself, and when it does a cold start it now waits a moment for exposure to settle (and the student to compose) before taking the comparison snapshot.

# v1.3.1
- Fixed the Proctoring settings page save bar rendering as a misplaced dark box floating mid-page. The bar reused Moodle's Bootstrap column wrapper (offset-sm-3 col-sm-3), whose width caps squeezed the note text, and its viewport-fixed positioning broke under theme ancestors with CSS transforms. The submit button now moves into a clean bar appended as the form's last child, floated with position: sticky (immune to transformed ancestors) as a rounded tray 16px above the viewport bottom while scrolling, settling into flow at the end of the page.
- Fixed the Risk factor scoring page save button rendering as a bare Bootstrap button at the bottom-left. Its sticky save bar (with the "Changes apply to new attempts" note) never activated because the code required a .form-buttons wrapper that Moodle 4.5 does not render; the bar is now built the same way as the settings page's and aligns with the 1080px card column.
- Data retention card: the "Delete all records" area now reads explanation-first — the warning text sits above the red button with proper spacing — and the heading is corrected to "Delete all records captured during exams".

# v1.3.0
Redesigned the per-student report's Webcam captures and Suspicious activity tabs to match the approved mockups (Claude Design: "Proctoring Report Tabs Redesign").
- Webcam captures tab: leads with an identity verdict band — profile photo next to the best-scoring capture with a plain-language verdict ("Identity confirmed" / "Possible identity mismatch" / "Photos not analyzed yet") derived from the per-photo face-match results, the student's name/email, and the Analyze action relabeled to say how many photos remain ("Analyze remaining N photos"). The old two-table layout is replaced by a responsive photo grid where each capture carries a colored status ring and badge (green matched with score, red mismatch, yellow no face, grey not analyzed), client-side filter pills with counts (All / Matched / Mismatch / No face / Not analyzed), the capture cadence ("One photo about every 30 seconds"), and a color legend. Lightbox viewing and the analyze flow are unchanged.
- Suspicious activity tab: the flat 6-column event table is replaced by a reviewer-first story. A new pure grouping class (\quizaccess_proctoring\local\activity_grouper, unit-tested) folds the raw event stream into away-from-exam episodes — "The student left the exam window 5 times" — with a rollup line ("The 42 raw browser events below boil down to 5 moments away, totaling about 1 min 40 secs"), and an attempt timeline bar marking each absence (orange) and absences with desktop captures (red). Each episode is a collapsible card showing when it started, how long it lasted, what else was recorded (pastes right after returning attach to the gap), any desktop capture inline with its per-event AI review, and the raw monospace event rows for auditing. Flagged events outside any gap (audio, shortcuts, phone) stay as standalone cards; mouse-edge wiggles and other routine noise collapse into a "Show N routine events" drawer so they stop drowning out real findings. Every raw event remains visible — nothing is dropped, only regrouped.

# v1.2.1
- Sharper ID verification captures. The ID document camera now requests up to 2560x1440 from the device (previously 1280x720), so cameras that support 1080p or better deliver a much more detailed frame, and the cropped ID image is kept at up to 1920 pixels wide (previously capped at 1280, and as low as 640 after cropping). Captured ID images are now saved as high-quality JPEG instead of PNG, which keeps the larger captures fast to upload without visible quality loss; stored filenames now carry the correct extension for their actual format.
- Blur rejection at capture time. When the student clicks "Capture ID image", the final full-resolution crop is checked for sharpness; a blurry capture (camera hunting for focus, motion blur, dirty lens) is rejected with a new "The captured image looked blurry..." message telling the student to hold the ID steady, fix lighting, or adjust distance, instead of being accepted and failing later at review or OCR.
- Sharper identity/face verification selfies. The live webcam capture used for the ID face match and the face preflight is now at least 640 pixels wide. Previously it inherited the in-quiz camshot width setting (default 230, floored to 240), so the image the face matcher received could be tiny; the camshot setting still controls the periodic in-quiz captures. Preflight captures also no longer upscale beyond the camera's native resolution.

# v1.2.0
Starts the 1.2 series, bundling the admin/report redesign work from the 1.1.40–1.1.43 entries below (settings page, Exam integrity review queue, Risk factor scoring cards) with their follow-up fixes. Going forward, minor versions mark feature releases and patch versions mark fixes.
- Risk factor scoring page: Moodle validation feedback is no longer hidden with the original settings rows. When a save is rejected (e.g. a non-integer risk level or factor cap), the error message rendered in the original (now hidden) row is relocated next to the relocated input inside its card, so the reason the save failed stays visible.

# v1.1.43
- Fixed the Risk factor scoring page rendering the raw Moodle settings list above the redesigned cards. The transform now hides each original settings row from JavaScript (tagging it directly) instead of relying on a CSS child selector, which did not match Moodle's actual settings markup nesting, so only the redesigned cards show.
- Fixed the settings-page toggle running off the right edge on narrow admin content widths: the setting-row control column can now shrink (minmax(0, max-content)) instead of being pinned to its min-content width, so the toggle always stays within the card.

# v1.1.42
- Removed the redundant heading banner from the top of the Proctoring settings page (the "Site-wide exam supervision / Proctoring settings / Choose how exams are supervised…" block), which duplicated the Moodle settings page heading. The settings search box is kept.
# v1.1.41
- Redesigned the Overall reports page into an "Exam integrity review" queue matching the approved mockup. It now leads with clickable pulse cards (waiting for review, proctored attempts, clean, escalated), review-queue view pills (Needs review / All attempts / Reviewed), and expandable attempt cards that show the score with its risk band, a plain-language signal summary, the detected signals, the score breakdown, and per-attempt actions. The review queue maps onto the existing risk-hold lifecycle — an active hold needs review, a released hold is reviewed, and a confirmed/auto-failed hold is escalated — so "Mark reviewed — no concern" and "Escalate to integrity case" reuse the existing release/confirm actions with no new data model. Only actionable (held) attempts enter the Needs review queue; an unheld attempt that still has violations is shown as "Flagged" under All attempts rather than parked in the queue with no available action. Course/period/sort filters are preserved.

# v1.1.40
- Redesigned the Risk factor scoring admin page to match the approved mockup. Factors are now grouped into cards (Webcam & identity, Screen & monitors, AI tools & copying, Keyboard shortcuts, Audio & pacing), each row showing a toggle, points-per-event and maximum-points fields, and a live "share of score" bar. The cap toggle shows a live "if every factor fired at its maximum" total; the Low/Moderate/High/Critical boundaries have a gradient editor that keeps its order automatically (and now writes the corrected order back so saved values never invert); the false-positive tuning panel and a sticky save bar round it out. Implemented as a JS transform over the existing settings form, so the underlying config keys, validation, and save are unchanged.
# v1.1.39
- Settings page now inherits the LMS theme background instead of forcing a hardcoded grey on the main content region. The white setting cards keep their borders, so they stay delineated on any theme.

# v1.1.38
- Settings page UX: made the setting rows uniform and fixed the save bar so it floats. Every control (toggles, dropdowns, text fields) now aligns to one shared right edge with a consistent field width, and labels reclaim the horizontal space the old fixed control column was wasting. The save bar, previously a last-in-flow sticky element that never actually floated, is now a fixed bottom tray that stays pinned to the viewport while scrolling and clears the content above it; its Save button was also darkened to meet colour-contrast guidelines. Small muted-grey and font-size adjustments across the page for legibility. CSS-only.

# v1.1.36
- Accessibility pass on the report Summary verdict card. All text sizes moved from small fixed pixels (11-13px) to larger rem-based sizes that respect user font-size preferences (body text ~15px, secondary text no smaller than 13px, headline and score enlarged). Muted grays and the Low/Moderate/High/Critical zone and pill colors darkened to meet WCAG AA 4.5:1 contrast, the "View captures" button background darkened so its white label passes contrast, and keyboard focus outlines added to the button, false-positive actions, and collapsible section toggles.

# v1.1.35
- Privacy: the finding-reviews table is now covered by the privacy provider — declared in the metadata, included in user data exports (for the student and the reviewer), and anonymized on deletion (student id, reviewer id, and the reviewer note, which describes the student's evidence). Also fixed a latent duplicate named-parameter bug in the risk-holds export query that would have failed exports for users with holds.
- Uncapped scores: the auto-release risk ceiling is now aware of the score cap setting. The ceiling counts as disabled only when it exceeds the maximum achievable score (100 with the cap on; the sum of enabled factors' caps with the cap off), so an expired hold with an uncapped score such as 135 is retained by a ceiling of 101 instead of being auto-released.
- CI: restructured the Moodle Plugin CI workflow from 39 jobs to 7. Environment-independent checks (phplint, validate, savepoints, mustache) now run once in a dedicated static job that also runs the Moodle code checker informationally; PHPUnit runs on a trimmed matrix - full database spread on the production series (4.05), min/max PHP on the latest stable (5.02), and one non-blocking experimental lane against Moodle main. Fixed the finding-reviews schema declaring an empty-string default on a NOT NULL CHAR column, which XMLDB rejects with a debugging message that failed the CI install step.
- Reviewers can now mark a risk finding as a false positive directly on the per-student report (requires the review-risk-holds capability). A marked finding stops adding risk points immediately — the attempt score recomputes everywhere it is displayed — and stays visible as a muted "excluded from score" card with the reviewer's name and date and an Undo action; its events leave the flag timeline and the "Needs review" count. When the corrected score falls below an active hold's threshold, the hold banner suggests releasing it. Marks are stored with a full who/when audit (undo revokes rather than deletes).
- Added a "False-positive review data" section to the Risk factor scoring admin page: active marks per factor with the most recent mark date, so factor points, caps, and detection thresholds can be tuned from evidence rather than guesswork.

# v1.1.34
- Added optional webcam phone detection (default off; site setting "Detect phones in webcam images"). When enabled, the attempt page runs TensorFlow.js COCO-SSD object detection on the live webcam feed in the student's browser; a phone-like object must stay visible across three consecutive checks (with a configurable confidence threshold and a 90-second cooldown) before one "Phone detected" event is logged with the webcam frame attached as evidence. Events score through a new "Phone visible in webcam" risk factor (12 points, capped at 24 — tunable on the Risk factor scoring page), appear on the report's finding cards/timeline with the frame inline, and route through AI image review with a phone-specific prompt. Detection can be waived per student via a new Manage overrides requirement, the privacy notice discloses it automatically, and the feature stays silently off until the object-detection libraries are vendored into thirdpartylibs/objectdetect (see the README there).

# v1.1.33
- Redesigned the Summary tab of the per-student proctoring report. A verdict banner now leads with the score, risk-level pill, plain-language session summary, and a "Review captures" shortcut; below it a score meter shows where the attempt sits against the configured level boundaries. Flagged factors render as "Needs review" finding cards with event counts, points, an explanation of what the evidence means, and inline desktop-capture thumbnails; a flag timeline places each event between attempt start and submission. Checks that recorded nothing are collapsed into a "Passed" list, disabled factors are listed as "not monitored", and the raw per-factor scoring table is kept under a collapsed "Scoring details" section.

# v1.1.32
- Removed the yes/no "Overview" table from the per-student report. Every row duplicated a count already shown (with points) in the risk score details table, which also covers seven more evidence types; the plain-language session summary serves the quick-read purpose. Also drops the extra event-count queries that only fed this table.

# v1.1.31
- Added a "Cap attempt risk score at 100" option (default on) to the Risk factor scoring admin page. When disabled, the attempt risk score is the raw sum of all factor points and can exceed 100; thresholds, level boundaries, and the auto-release ceiling compare against the uncapped value. Reports keep the "score/100" label.

# v1.1.30
- Added a "Risk factor scoring" admin page (AI proctor settings, between Overall reports and Review diagnostics). Every risk factor can now be enabled/disabled and its points-per-event and maximum points configured; disabled factors score nothing and are hidden from risk score details. Also made the Low/Moderate/High/Critical risk-level boundaries configurable (defaults 20/50/80, clamped so they never invert). Shipped defaults match the previous hardcoded model, so scores are unchanged until an admin edits them. Because scores are recalculated from stored evidence on view, changes also affect scores displayed for past attempts; existing grade holds keep their recorded score.

# v1.1.29
- Desktop violation screenshots are now captured regardless of the multi-monitor policy. v1.1.22 skipped in-quiz desktop capture when multiple monitors were blocked (to avoid re-prompting for the screen share on every quiz page), which also silently stopped attaching desktop screenshots to violation events in the quiz report. Auto screen-share persistence mode now always uses the helper window on desktop, so the verified share survives page navigation and violation screenshots are recorded in every multi-monitor mode.

# v1.1.27
- Overall reports: the "violations" count now counts only suspicious browser events (matching the risk calculator) and ignores routine recovery events such as tab_visible, focus_returned, and mouse_returned_window, so totals and sorting are no longer inflated.
- Overall reports: the active-hold and AI-flagged summary cards now reflect the current filter (course, period, and minimum violations) instead of the whole window, so they no longer show counts for attempts outside the filtered result set.
- Fixed a potential failure in the automatic hold-release task: student decision notifications now pass an explicit context to format_string() and are fully guarded, so they cannot error when run from cron without a page context.

# v1.1.26
- Allowed teacher and editing-teacher roles to send webcam photos, so staff can take a proctored quiz for testing without hitting a "Proctoring send webcam photo" permission error. Granted to existing teacher/editing-teacher roles on upgrade (existing per-role overrides are preserved) and to new roles via the capability archetypes.

# v1.1.25
- Students are now notified (Moodle notification + email, per their messaging preferences) when a grade hold on their proctored attempt is released or confirmed. Added a new "Proctored quiz review decisions" message provider and two site settings: "Notify students of grade-hold decisions" (default on) and "Notify students of automatically released holds" (default on). Notifications fire from every path — the per-student report, the Overall reports dashboard, and the automatic review-window release task.

# v1.1.24
- Added inline "Release" and "Confirm violation" actions to the grade-hold column of the Overall reports dashboard, so reviewers can clear a hold (restoring the earned grade) or uphold it (setting the quiz grade to zero) without opening each student's report. Confirm shows a confirmation dialog, and both actions require the proctoring:reviewriskholds capability.

# v1.1.23
- Added a site-wide "Overall reports" dashboard under AI proctor settings: aggregates proctored attempts across all courses, with filters (course, period, minimum violations), sortable by violations or recency, plus summary cards.
- Added a "Time taken" column to the proctoring report and the per-student summary, showing attempt duration (and the average time per question).
- Added an optional risk factor that flags unusually fast completions. When enabled, an attempt whose average time per question falls below a configurable floor (default 15 seconds) adds to the risk score. Disabled by default.

# v1.1.22
- Fixed the desktop capture prompt reappearing on every quiz page when multiple monitors are blocked. In Auto screen-share persistence mode, the helper window is now used only when multiple monitors are allowed (keeping the verified share alive across navigation); when monitors are blocked, in-quiz desktop capture is skipped so students are no longer re-prompted on each page. Use "Always use helper window" to keep desktop capture active even when monitors are blocked.

# v1.1.21
- Cleared all remaining Moodle coding-standard (PHPCS) issues from the Catalyst plugin review: reordered language strings alphabetically in all three language packs, added `@covers` coverage annotations and missing return types across the PHPUnit suite, and marked the test classes final.

# v1.1.20
- Added multilingual ID name matching so ID verification accepts romanized, legal, and alternate profile names when checking extracted document names.
- Stabilized the external service authorization tests in CI with per-test process isolation and a Moodle 4.5 fixture fix.

# v1.1.19
- Avoided shipping a large AMD JavaScript payload on the proctoring admin settings pages.
- Added privacy provider regression tests covering metadata, context discovery, and per-user deletion.
- Fixed the privacy provider context query for risk holds.

# v1.1.18
- Added top-level admin settings shortcuts for common proctoring gates and tabbed navigation for the main settings groups.

# v1.1.17
- Reorganized the site admin quiz settings so AI proctor settings contains Review diagnostics and Cost estimate subpages.

# v1.1.16
- Added an admin option to blur quiz content when supported browser detection finds multiple active monitors during an attempt.

# v1.1.15
- Made the multi-monitor preflight checklist item span the full checklist width so long action messages wrap inside the panel.

# v1.1.14
- Reused a passed ID verification live face capture to complete the face recognition preflight step when both checks are enabled.

# v1.1.13
- Disabled automatic ID photo capture and gated the manual capture button on a steady green ID-in-window state.

# v1.1.12
- Extracted risk scoring and outbound endpoint validation into local service classes, preserving existing compatibility functions.
- Rejected outbound API endpoints with invalid explicit ports before DNS resolution.
- Refreshed the README to remove screenshots and document the current Saylor Proctored Quiz setup, monitoring, review, and reporting workflow.

# v1.1.11
- Made the ID camera guide smaller, changed its feedback to red/green in-window states, and required all four ID edges before auto-capture.

# v1.1.10
- Required multiple ID-card edges before browser auto-capture can start the steady-hold timer.

# v1.1.9
- Tightened ID auto-capture detection so textured backgrounds do not start the hold timer without a document boundary.

# v1.1.8
- Split ID detection from the steady-hold timer so auto-capture progress starts only after an ID-like document is visible.

# v1.1.7
- Added blue/green ID guide feedback while the document is detected and held steady before auto-capture.

# v1.1.6
- Added an optional ID verification requirement for students to provide both front and back ID images.

# v1.1.5
- Added ID verification suboptions for checking the ID photo, the ID name, or both.

# v1.1.4
- Added an admin option to show student-facing ID verification failure reasons.

# v1.1.3
- Slowed automatic ID image capture so the document must remain aligned for longer before capture.

# v1.1.2
- Added automatic ID image capture when the document remains aligned in the on-screen guide.

# v1.1.1
- Added an optional guided ID document camera capture with an on-screen alignment outline for pre-attempt ID verification.

# v1.1.0
- Added optional pre-attempt ID verification with ID image upload, live face capture, and Saylor/custom AI endpoint scoring.
- Added private ID verification evidence storage, retention cleanup, pluginfile access controls, and Privacy API export/delete coverage.
- Added preflight gating so students cannot start a proctored quiz until the server records a passing ID verification result when enabled.

# v1.0.2
- Hardened daily proctoring report email recipients so external addresses require explicit admin opt-in.
- Scoped daily report rows for Moodle-user recipients to attempts they can view with proctoring report capability.

# v1.0.1
- Added Moodle `RISK_PERSONAL` metadata to capabilities that submit, view, analyze, or delete proctoring personal data.

# v1.0.0
- Marked the Saylor Proctored Quiz plugin as the first stable v1 release for Moodle 4.5.
- Added P0/P1 security hardening for pluginfile access, destructive actions, browser-submitted proctoring data, analysis actions, Privacy API coverage, and outbound AI endpoints.
- Added Moodle Plugin CI workflow coverage for Moodle 4.5.
- Fixed Moodle 4.5 XMLDB install validation issues found by CI.

# v1.6.16
- Renamed the displayed plugin name to Saylor Proctored Quiz.
- Removed Proctoring Pro promotional copy and links from plugin settings and user image pages.

# v1.6.17
- Added a student report overview/status table for common proctoring checks.

# v1.6.15
- Renamed the Custom AI endpoint URL setting label to Saylor AI endpoint URL.

# v1.6.14
- Removed the retired third-party face matching service settings and runtime integration.
- Kept Custom AI API as the only external face matching method.
- Added an upgrade step to clear retired face matching configuration from existing installs.

# v1.6.11
- Added Brazilian Portuguese language support 
- Add elearning product and proctoring pro version link

# v1.6.10
- Fixed unstallation issue where the plugin could not be removed due to a missing database table.
- Fixed users list page to exclude deleted users and ensure proper pagination.

# v1.6.9
- Added Spanish language support with a complete translation of 240 strings.
- Internationalized the report search UI by replacing hardcoded text with language strings.
- Updated report template to use internationalized placeholders for search functionality.
- Fixed minor whitespace issue in version.php.

# v1.6.8
Updates:
- Designed the student table header for improved visual consistency and readability.
- Renamed Proctoring Summary Report to Course Report.
- Enhanced the search functionality to allow searching by username in addition to email.
- Removed the Proctoring Promo Page, as it is no longer included in any pages.
- Added an identity mismatch indicator — if a user’s identity does not match, a ⚠️ icon will be displayed.

# v1.6.7
- Settings design changed according to moodle feedback
  
# v1.6.5
- Implemented language file support for JavaScript.
- Used the prefix `proctoring-xxxx` for CSS selectors to avoid style conflicts
  

# v1.6.4

## Fixed
- Ensured CSS uses properly namespaced selectors to prevent UI conflicts.
- Fixed missing language strings.
- Resolved errors in scheduled tasks.

# v1.6.3

## Improvements  
- Removed unused variables and optimized database queries.  
- Ensured placeholders in SQL queries for security.  

## Bug Fixes  
- Fixed pagination issue in user list.  
- Resolved image upload exception and Apache log errors.  
- Fixed `rand()` function error in scheduled tasks.  

## Security  
- Added missing capability checks in web services.  
- Validated `sesskey` before executing actions.  

## Code Standards  
- Fixed third-party library paths and ensured localization.  
- Resolved PHP warnings and improved PostgreSQL compatibility.  


# v1.6.2
### Updated

- User list pages are now sortable in both ascending and descending order.
- Added notification when analyzing the image.
- Corrected breadcrumb added for better navigation.
- Removed hardcoded string.
- Full name is now displayed in the user list page.

# v1.6.1

### Bug Fixes
- **Security Issue (#108):** Fixed user image exposure via public URLs in the Proctoring Plugin.

### Changed
- **Delete All Images (#69):** Optimized image deletion using a cron job to handle large file volumes efficiently.

# v1.6.0

### Updated

- Image upload with face is now handled on the server side.
- Code refactored to comply with Moodle standards.
- Settings page UI updated.
- Search box added to the user list.
- Pagination added to the report page.

# v1.5.1

### Updated

- Fixed the images count in the Proctoring summary report
- Redesigned the user interface of the Proctoring Pro promo page
- Added a proctoring pro promo banner in the users list page

# v1.5.0

### Updated
- Discontinued AWS Rekognition support from the version 1.5.0.
- Removed vendor folder containing AWS SDK.
- Some CSS fixes.
- Removed proctoring log button.

# v1.4.2

### New Features
- New option in face match method named as **None** at Proctoring Settings.

- Turned off Face Recognition models when face match method is either AWS or None.

### Updated
- Updated Video preview in the existing modal when **Validate Face Before Starting Quiz** is enabled.


# v1.3.2

### Release Notes:
- Updated plugin required version to 2023042400 (Moodle 4.2 stable).
- Updated release version to '1.3.2'.



# v1.3.0

### New Features
- Added new Custom AI API for face matching.
- Added Custom AI API field in the settings page for face verification.
- Added custom AI API Key field in the settings page for face verification.

### Update:
- New report page with proctoring pro promotional page.


### Removed

- Username and Password from the settings page.

# v1.5.1 

- Responsive Mobile View for Start Attempt and Proctoring Report
- Change the settings name for clarity.
- Checked automatic analysis of all images (-1) and five random images.
- Fixed Promotion page 
- Fixed the issue where the user image remained in the database after being deleted by the admin.
- Change Face Validation status: 'True' to 'Face Match', 'False' to 'Face Not Match',
 and if the site admin has not uploaded the user, display 'Face Not Found, please contact admin'.
- if the user doesn't upload an image, a warning will be shown, and they will be redirected to the upload page.
