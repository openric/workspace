# Outside installer's pack

For someone who has never worked on the OpenRiC Workspace and is asked to install it, on a server of their own, from what is published. Prepared on 4 December 2026 for roadmap R1, the last of the hardening items the external assessments of 7 and 8 November 2026 asked for before the Workspace holds an institution's records.

The point of the exercise is the documents, not you. If you need to ask the developers anything, the documents failed, and that is a finding. Write it down and carry on.

## What you are given

The public repository, https://github.com/openric/workspace, and nothing else: no account on our servers, no copy of our settings, no call with us beforehand. Read, in this order, `README.md`, `INSTALL.md`, `deploy/README.md` and, if you choose Docker, `docker/README.md`. `SECURITY.md` says what the Workspace claims about itself; part of your job is to tell us where an install leaves those claims untrue.

You need a clean Ubuntu 24.04 server (a virtual machine is fine) with 4 GB of memory, 2 processors and 40 GB of disk, a host name that resolves to it if you want TLS, and `sudo`. Nothing of Heratio, AtoM or an earlier Workspace may be on it.

## The three ways in

Do at least one, and note which. If you have the time, do the one-command install first and Docker second, on separate servers.

1. **One command.** Clone, check out the newest release tag, and run `sudo bin/install` with the options `INSTALL.md` gives. A stopped run must carry on when run again; stop it once on purpose (Ctrl-C during the packages stage) and say whether it did.
2. **Docker.** As `docker/README.md` says. Leave one `CHANGEME_` value in place first and confirm the Workspace refuses to start.
3. **By hand.** Sections 1 to 10 of `INSTALL.md`, step by step. This is the slowest and finds the most; choose it if you are a systems administrator who will run the Workspace for an archive.

## What to check when it is up

Work down this list and keep the output of each command. Nothing here needs the developers.

| # | Check | Pass when | Keep |
|---|---|---|---|
| I1 | `sudo -u www-data php artisan workspace:preflight` | It passes with nothing waived | The output |
| I2 | Sign in as the administrator with the password shown once | Signed in; the password is not in any log or shell history | A note of where the password appeared |
| I3 | Admin, Operations | No problem shown; the scheduler's heartbeat is fresh after five minutes | A screen |
| I4 | Make a unit of description and upload a JPEG and a PDF | Each gets its reference copy and thumbnail; its Preservation section shows ingestion, digest, virus check and format | Screens |
| I5 | Upload the EICAR test file (eicar.org) | Refused as infected, or kept as not scanned only if you chose no scanner | The message |
| I6 | `sudo -u www-data php artisan workspace:audit:verify` and `workspace:ocfl:verify` | Both report no problem | The output |
| I7 | `curl -sI https://YOUR-HOST/discover` and the same for a delivered file | HTTPS only, HSTS, X-Frame-Options or frame-ancestors, nosniff; a file carries `Content-Security-Policy: sandbox` | The headers |
| I8 | The files worker | `systemctl status` shows it running, and it has no outside network (INSTALL.md section 8): from inside its unit, `curl https://example.org` fails | The output |
| I9 | `bin/backup`, then `bin/restore` onto a second fresh install | The restore verifies the audit chain, the object store and every digest, and the counts match | Both logs |
| I10 | Update: install the release before the newest, then follow `deploy/runbooks/updating.md` to the newest | The update finishes and I1 and I6 still pass | The output |
| I11 | Optional parts you chose (`--demo`, `--modules=`, Fuseki) | Each does what `INSTALL.md` says | Notes |

I9 is the witnessed restore the roadmap keeps for last. If you run it, say so clearly in your report, because it is a condition of V0.1 and we will want to repeat it with you watching.

## What to write down as you go

Keep a plain log with the time of each step, the command, what happened, and anything you had to guess. For every place you were stuck, note:

- the document and section you were reading;
- what you expected, and what happened;
- how long it cost you;
- how you got past it, if you did.

Count a missing package, a wrong path, an unexplained setting and a step that only worked the second time as defects of the documents, even if you knew the fix. A step you could only finish by reading the code is a defect too.

## Your report

One dated document, signed by you, with:

1. the commit or tag you installed, the server, and the way in you used;
2. the table above with Pass, Fail or Not done for each row, and the evidence;
3. every defect, each with the steps to repeat it and how badly it stopped you (blocked, slowed, cosmetic);
4. the total time, and how much of it went on defects;
5. whether you would run this for an archive, and what would have to change first.

Send it to the address in `SECURITY.md` if it contains a security problem, and otherwise as an issue on the repository, titled "Outside install report" with the date. We publish a summary in `governance/` with your name only if you agree.

## What this pack does not ask

Load testing, penetration testing and the archivist's acceptance are separate packs (`SECURITY-TESTER-PACK.md`, `ARCHIVIST-PACK.md`). Do not test against workspace.openric.org; it is our demonstration and is reset every night.
