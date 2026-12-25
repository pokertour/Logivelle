# Fleet operations

Instance administrators can open **Administration → Fleet operations**. After upgrading, run the standard migrations and keep the scheduler running. Existing agents remain independent with no window until you opt in.

![Fleet update waves and buffer history](images/waves.png)

1. Select a managed host. Use Configuration templates to reuse collection settings. Check the version history for changes. New revisions record the operation and actor when available.
2. Assign a group such as edge. Put one pilot in wave 1 and the remaining hosts in wave 2. Save each host separately. Set a daily UTC start hour and duration if needed. A window starting at 23 UTC for three hours closes at 02 UTC.
3. Check for a verified agent release under Agents. **Deploy by wave** queues eligible members of the saved group, including those in manual mode. Each host must support managed updates.
4. Watch the pilot. Later waves wait until every lower wave host has checked in within three minutes, reports at least the target version and has succeeded on its latest update job for that target if one exists. Investigate stale, failed or rolled back pilots before proceeding. An ineligible older pilot can block the group.
5. The same gates apply at update start for scheduled, automatic and manual jobs. A window ending does not stop a running job. Agents retrieve instructions on synchronization.

The scheduler samples recent agents every five minutes and retains seven days of buffer usage. Inspect peaks over 6 hours, 24 hours or a week. Missing samples do not imply an empty queue. Run a source diagnostic and wait for the next sync. For access errors, verify the service account can read the specific file or journal.

[Agent 0.15 for Windows](https://github.com/pokertour/Logivelle-Agent/tree/v0.15.0) forwards new Application or System events using a stream key and a persistent cursor. It starts at the end on first launch. Use Task Scheduler for startup. This standalone collector has no central enrollment or fleet updates.
