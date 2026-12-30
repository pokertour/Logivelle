# Dashboard controls

On Overview or an application dashboard, open the three-dot menu on mobile. Select a saved view or start from a template.
![A named route widget on a filtered checkout dashboard](images/studio.png)


- Changing the application keeps the selected stream only when it belongs to that application. On mobile, open **Filters** and select **Apply** to commit the draft. Custom periods use UTC and require the end to follow the start.
- Open **Edit widget** to name a chart and choose the top 3, 5, 8 or 12 values for bars and tables. Clear the title to use the field name. Select **Apply** before **Duplicate** to copy changes. The copy appears alongside the original with independent settings and the same pinned filters. Each view holds up to eight widgets.
- In advanced search, type `rou` to find `tags.route` when present. Try `status:>=5` for numeric suggestions. Arrow keys select a suggestion and Tab or Enter accepts it. Editing a term preserves subsequent filters.

- Move a widget by dragging its heading or using the arrows. Choose 25%, 50%, 75% or 100% width. Smaller screens adapt to two or one column.
- The bookmark on a widget captures the current filters and period, replacing any previous pin. Use the reset arrow to follow the dashboard again. The pinned label applies its filters to the dashboard.
- Select **Compare** for the previous period, then save the view to remember the setting. The overview metrics show the prior count and signed difference. Percentages are omitted for a zero baseline. Comparisons use the same filters and the immediately preceding non-overlapping interval, with inclusive UTC seconds. All time has no previous window. Incident state reflects current status for incidents seen in each window. Retention can reduce historical counts.
- **Save view** persists layout, pins, filters and comparison. Use another name for a copy. Application administrators can share with current application members and copy a signed-in link. Overview views are personal.

## TV mode

Star the saved views to display within this application or Overview. Review the list in **TV mode**, then start rotation. Only your favorites in that scope participate, in name order. Personal favorites are also visible on the screen. Check that the audience is authorized. The browser remains signed in.

Select 15, 30, 60 or 120 seconds. Pause stops rotation, not normal refresh. Use Next to advance or Exit to restore the prior filters, layout and pagination. If the browser declines full screen, the dashboard fills the page. A hidden tab skips advances.

![TV dashboard](images/tv-fr.png)
