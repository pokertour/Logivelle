# Personal workspace

Press **Ctrl K** or **Cmd K**, or tap the magnifier. Type an application, page or dashboard name. Use the arrow keys to highlight a result and Enter to open it. Escape closes the dialog. Press Enter in the input to search accessible logs directly, for example with `level:error`.

![Quick search across authorized applications](images/quick.png)

Use the star beside a result to pin up to twelve personal shortcuts. Losing access hides the corresponding destinations. To choose a landing dashboard, open a saved view and toggle **Open at sign-in**. A requested protected link takes priority at login. Dashboard favorites still control full-screen rotation.

Use **More tools** for less frequent application actions. On small screens, expand **Filters** in Live Tail to change the query. Refresh backs off from three to fifteen seconds when idle and pauses offline, in background tabs, during manual pause or while inspecting a log. The offline banner warns when displayed data may be stale.

The trail above each page names the application or **Administration**, then the current section. On wide screens the sidebar lists the administration sections. On small screens or with the compact sidebar, use the section menu above the page. Error pages follow the browser language and the saved theme, and they do not need the database.

## Explore surrounding events

Open an event from the explorer or live tail. Choose **View context** in its drawer. Start with five entries before and after the selection or expand to ten or twenty-five per side. The default scope is the same stream. **All streams** stays within the selected application. Context uses reception time, then event ID for ties, independently of the current search and period. Click a neighbor to inspect it. Close the drawer to return to the existing results and filters.

![Neighboring events inside the event drawer](images/neighbors.png)
