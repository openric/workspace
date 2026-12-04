# Archivist's pack

For a working archivist who has not used the OpenRiC Workspace before and is asked whether it can hold their institution's descriptions. Prepared on 4 December 2026 for roadmap R1. It is the human half of `governance/V0.1-ACCEPTANCE-SCRIPT.md`: that script lists the eleven steps and the evidence for each; this pack is what you need to do them, in a day and a half, with a witness beside you.

We are not asking you to learn the Workspace first. Come to it as you would to a new system at a new post. Where you cannot see how to do something, the Workspace has failed, not you. Say so, and ask the witness to note it.

## Before the day

You need a Workspace installed by someone other than its developers (`INSTALLER-PACK.md`), with the demonstration dataset loaded (`php artisan workspace:demo`). That gives a synthetic parish council's papers, marked "(synthetic)" in every title, and two accounts besides the administrator's: `archivist@demo.invalid`, who may describe, and `reader@demo.invalid`, who may only read. The installer tells you the password. Ask for a second administrator account in your own name too, since step 7 needs two people.

Bring, if you can, a real but non-confidential example from your own holdings: a small series with a creator that changed its name, a few scans, and a finding aid in EAD or a spreadsheet. Your own material finds more than ours does. Bring nothing that is closed, personal or under embargo.

Read `governance/V0.1-DEMONSTRATION-SCENARIO.md` for the sample data, and keep the help open (`/help`, or the Help link at the foot of every page). Help is part of what is being tested.

## The day

Do the steps of the acceptance script in order. Below is what each one asks of you in practice, with the places archivists most often get stuck in other systems, so you can tell us whether this one is different.

**1. The install.** Not yours: read the installer's report and check the site answers.

**2. A repository, a fonds, a series and an item.** Then move the item to another series and rename it. Note the item's identifier (its IRI, shown under Identifiers) before and after: it must not change. Ask yourself whether you could explain to a colleague what the level of description and the RiC term shown beside each field mean.

**3. A creator whose context changes.** A council succeeded by a municipality; a town clerk's post held by two people in turn; the activity of keeping minutes; the ordinance that required it. Relate them with dates and a source for each relation. Then open each from the other end: the municipality's page must show its predecessor, the post must show both holders with their dates. This is the heart of RiC, and the step where a system built on ISAD(G) usually forces a workaround. Tell us if you had to invent one.

**4. A disputed creator.** Two sources disagree on who made a letter. Record both. Ask a colleague to reject one with a reason. Then sign out and look at the public page: it must say the creator is disputed and show nothing of a rejected machine guess.

**5. Two languages.** Describe in English, then add Afrikaans (or your second language). The English must stay as you wrote it. Export the record (step 9) and check each value says which language it is in.

**6. Carriers.** A paper letter, its master scan, a viewing copy, and a carbon copy you know existed but is lost. Relate them as derived from one another. Put the master under embargo and, signed out, try its address: it must be refused. The lost copy must stay described, with no file.

**7. Review and publication.** Submit a draft for review. Your second account approves and publishes it. Before that, as a visitor, try to find the draft by search, through the API (`/api/ric/v1`), OAI-PMH (`/api/ric/v1/oai`), IIIF and an export: only the published must be found. The witness keeps the refused requests.

**8. By keyboard alone.** Put the mouse away. Find the item in search, in the tree, and in the relationship graph's list. Note every key you used and every place you were stuck.

**9. Export and import.** Export the fonds in every format offered. Each export page lists what that format leaves out: read it and say whether it is honest. Import the RiC-O export into a second institution (the installer can make one; see `SECURITY-TESTER-PACK.md`). Identifiers, languages, dated relations and evidence must survive; whatever could not be linked must be listed.

**10. Restore.** The installer's step, kept for last on purpose. If it has been done, read its log; if not, write "Not yet" and move on.

**11. Your report.** Below.

## Your own material

If you brought a finding aid, import it (`/imports/new`) as a dry run first, then for real. Say what came across, what was lost, and whether the report told you so. Then describe one item of it from scratch and compare the time taken with your current system.

## What to note as you go

The witness keeps the evidence the acceptance script lists. You keep a short note of every point where you:

- did not know what to do next, and how you found out;
- had to describe something in a way you would not accept in your own catalogue;
- saw a word, label or translation that an archivist would not use;
- were surprised by what the public could or could not see.

Use your profession's words, not ours. "The system has no place for a former name that is still in use for searching" is worth more to us than "a field is missing".

## Your report

One dated page or two, signed by you and the witness, with: the steps done and not done; for each defect, what you were doing, what you expected and what happened, and whether it would stop you using the Workspace, slow you, or merely annoy you; what you would need before your institution put its only copy of a description in it; and anything it does better than what you use now. The witness adds the evidence and the steps to repeat each defect.

Send it as an issue on https://github.com/openric/workspace titled "Archivist acceptance report" with the date, or to the address in `SECURITY.md` if you would rather it were not public. We will answer each defect in the issue, and publish your name only if you agree.

## What this pack does not ask

Screen-reader use is reviewed separately by people who use one daily. Load, penetration testing and the security review are the security tester's (`SECURITY-TESTER-PACK.md`). Describing one record in two record sets at once is not in V0.1, as the acceptance script says.
