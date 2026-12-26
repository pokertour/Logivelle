# Visual workspace

Open **Appearance** in the header to choose Obsidian, Midnight, OLED or Arctic, an accent color, row density and text size. Compact navigation expands on hover or keyboard focus on desktop. Star applications to move them up and expand an application to cycle its icon. The count shows open, working and waiting incidents at the time the menu loaded. It does not certify application availability. Preferences belong to this account in this browser. Reduced motion also follows the operating system.

**Ctrl K** or **Cmd K** opens quick search. On mobile use the magnifier. Search applications, saved dashboards and pages, pin destinations, or run one of the last four global searches in this session.

## Dashboard

The four small charts cover 24 equal intervals of the displayed range. An incident seen in two intervals contributes to both but only once to the total. Use **Compare** for previous-period changes. Zero baselines have no percentage. The intensity strip focuses the corresponding chart bar. Press Enter to zoom. **Activity calendar** queries the 84 UTC dates ending on the last day of the range, up to its end time. It keeps the other dashboard filters. A blank date may reflect expired data. Select a cell to inspect the whole UTC day.

Drag widget headings to reorder and drag the horizontal handle to resize in quarter steps. The existing buttons and width selector also work without dragging. Save the view to retain changes. Expand a geographic widget to inspect locations, zoom into clusters and filter by country. An unclustered point briefly lights up when its displayed count increases, including after filter changes. Map data remains approximate and follows the selected period.

## Reading events

The log table highlights literal searches and common IP, URL, date and exception patterns. Grouping folds consecutive entries on the current page with the same issue, level, environment and displayed message. The first entry opens its own details. Disable grouping to inspect individual payloads, which may differ. The JSON tree sits alongside the copyable payload. The incident timeline includes up to 20 deployments from the same stream and environment since the oldest displayed history record. A deployment is a timing clue, not proof of cause.

## Logivelle Pulse

![Pulse with synthetic traffic](images/pulse.png)

Open **Applications → your application → Pulse**. The screen polls every five seconds when visible. Pause stops polling. Resume or refresh for a new snapshot. Full screen is available from the top right.

Each line represents one of the 12 busiest streams in the last 60 seconds by receipt time. The dot shows the highest severity and moves faster as volume increases. These are aggregate indicators, not a replay of individual packets. Totals include all active streams. The centre shows events per second averaged over a minute. Incidents count distinct incident-level groups seen during the minute. Agents online counts distinct routed agents seen in the last 90 seconds, regardless of whether they sent an event. No host metrics, unassigned sources or credentials are displayed.
