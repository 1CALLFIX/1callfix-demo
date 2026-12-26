# Deeni Services: design (2026-12-26)

**Status: approved by the owner on 2026-12-26** (plan B, the teacher sets the fee, all proposed choices). Nothing is built yet.

**Changed the same day:** the owner agreed to test demand first (2 weeks, 5 teachers) with ordinary services made by
`deeni:pilot`. The page, teacher choice and monthly plans below are built only if 10 or more families ask and 5 continue.


**Why.** Next section agreed after Fresh. Families look for a trusted Quran teacher who comes home, and for someone to
arrange Quran khani, Aqiqah, Nikah or Dua. A quick search found no Indian app that books these home visits.

**Goals.** A family finds a teacher and asks for a trial class in a few taps; a teacher joins without typing much; the
owner controls every part. **Not goals:** religious rulings, Nikah registration papers, group classes, our own video
call system. **Must not happen:** any change customers can see while the section is off; an unchecked teacher shown;
a child's full name or photo shown to anyone.

**Approaches.** (A) A normal service category: quickest, but no monthly classes and no choice of teacher. (C) A list of
teachers to call: easy, but no attendance, payment record or income. (B, **proposed**) A Deeni page: home visits on the
existing service booking, plus a new teacher and class part.

**How it works**

*Release 1: page, home visits, teachers, trial class*
- Home visits (Quran khani, Aqiqah, Nikah, Dua) are ordinary services in a "Deeni" category. They reuse the existing
  booking, address, OTP, payment, franchise prices, cancellation and visit-charge rules, unchanged.
- Teachers are existing `Provider` partners with a new teacher profile: courses (Qaida, Nazra, Tajweed, Hifz), who they
  teach (child, man, woman), man or lady teacher, home and/or online, areas, languages, free times, monthly fee.
- A family filters, picks a teacher and asks for a trial class at a time. The teacher accepts or declines; no answer
  within the set hours closes the request and suggests other teachers. The trial is free (proposed).
- Shown only after ID check, a masjid or madrasa reference and staff approval.

*Release 2: monthly plans*
- After the trial the family picks days and time and pays the month online or by wallet; no cash (proposed).
- No automatic charge: a reminder before the month ends, then the family pays again (proposed).
- Each class is marked by the teacher and seen by the family. A class the teacher misses gets a make-up class; if none
  is given, its share is refunded through the manual money approval model, never automatically.
- The teacher is paid after the month's classes, less commission (proposed), as function halls do after the event.
- Fee: the teacher sets it and 1CallFix takes a commission (proposed). Commission % is a Super Admin setting; empty
  means monthly plans cannot be sold.
- Online classes: the teacher adds their own video call link, shown only to that family.

**Children.** The account holder is the parent. Only the child's first name and age group are stored. The parent agrees
that an adult is at home during classes. A Report button goes to the admin queue.

**Control.** Super Admin → Deeni Settings: main switch (off), teachers can join (off), and a switch each for home
visits, trials, monthly plans, online classes, every course and every visit type. Per franchise or zone where Fresh
does it. When the main switch is on, something bookable must show at once.

**Rules it must follow** (each with a test)
- Any benefit: online payment only, cash rejected on the server.
- Homepage door follows the one location rule, tested with no location chosen (`HomeDoorsTest`).
- City-prefixed clean links, Share on every public page, Like and Share on teacher photos.
- Teacher work screen uses `<x-partner.tab>` with green 🕘 Past last; added to `PartnerTabsPatternTest`.
- Teacher pages added to `FillIn`, so staff and franchises can fill in details from WhatsApp.
- Test logins (a man teacher, a lady teacher) in `test-accounts`, with sign-in and disable tests.

**Before launch, by people.** A local aalim checks the list and wording, including "hadiya / service fee". Nikah means
arranging the Qazi's visit; the Qazi handles the official papers.

**Left to the builder:** table and class names, layout inside the approved screen pictures.
