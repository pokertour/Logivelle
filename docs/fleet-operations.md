# Fleet operations

Instance administrators can open **Administration → Fleet operations**. After upgrading, run the standard migrations and keep the scheduler running. Existing agents remain independent with no window until you opt in.

![Fleet update waves and buffer history](images/waves.png)

1. Select a managed host. Use Configuration templates to reuse collection settings. Check the version history for changes. New revisions record the operation and actor when available.
2. Assign a group such as edge. Put one pilot in wave 1 and the remaining hosts in wave 2. Save each host separately. Set a daily UTC start hour and duration if needed. A window starting at 23 UTC for three hours closes at 02 UTC.
3. Check for a verified agent release under Agents. **Deploy by wave** queues eligible members of the saved group, including those in manual mode. Each host must support managed updates.
4. Watch the pilot. Later waves wait until every lower wave host has checked in within three minutes, reports at least the target version and has succeeded on its latest update job for that target if one exists. Investigate stale, failed or rolled back pilots before proceeding. An ineligible older pilot can block the group.
5. The same gates apply at update start for scheduled, automatic and manual jobs. A window ending does not stop a running job. Agents retrieve instructions on synchronization.

The scheduler samples recent agents every five minutes and retains seven days of buffer usage. Inspect peaks over 6 hours, 24 hours or a week. Missing samples do not imply an empty queue. Run a source diagnostic and wait for the next sync. For access errors, verify the service account can read the specific file or journal.

[Agent 0.15 for Windows](https://github.com/pokertour/Logivelle-Agent/tree/v0.15.1) forwards new Application or System events using a stream key and a persistent cursor. It starts at the end on first launch. Use Task Scheduler for startup. This standalone collector has no central enrollment or fleet updates.

## Check a discovered source

![Agent check with a synthetic Nginx container](images/agents.png)

Use [managed agent 0.16.1](https://github.com/pokertour/Logivelle-Agent/releases/tag/v0.16.1) or newer. Avoid the Linux installer from 0.16.0, which has an outdated file checksum. Upgrade the agent without deleting its spool or configuration.

Open **Administration → Agents**, expand a host and click **Associate**. A unique case-insensitive match between the Compose project or image basename and an available application preselects it. Ambiguous matches remain blank. Check the destination manually. Container images and filenames are hints about the output format. For example, Nginx error logs may differ from access logs.

**Check source and preview** requests a one-time read through agent sync. Only instance administrators can ask. Up to three lines within 16 KiB are classified locally. Format, severity and line length appear as buttons. Click one to use that format for a new stream. No message text is returned. A second route to an identical input specification triggers a warning. A missing input, a permission failure or an unavailable collector does not create a route.

Only one check can be pending per agent. It expires after two minutes. Results are cached for one minute for the requesting administrator. The web and agent API workers must share a cache. Checks never change the reading position. New matching files are discovered at the next inventory refresh within allowed roots. Use the existing configuration, permission checks and route diagnostics for ongoing collection.
