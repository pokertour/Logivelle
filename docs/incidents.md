# Incident response and tickets

**Logs** contains each event. **Incidents** groups events at or above the application's minimum level. The default is error. Application administrators can change the threshold in **Streams and settings**. Changes apply to retained data without removing logs. Event threshold monitors remain independent.

![Incident list](images/incidents.png)

Select an incident inside its application. Developers and administrators can assign an application member or instance administrator, add internal comments and change status. Readers can inspect the timeline. Do not put credentials in comments.

- **In progress** marks active investigation.
- **Resolve** closes an incident. The next matching event reopens it.
- **Resolve in next release** waits for an explicit deployment marker on the same stream and environment with a different version. The baseline is the most recent deployment, falling back to the latest event. A matching event tagged with the newly deployed release reopens the incident as a regression. Send [deployment markers and versioned logs](operations.md#releases-and-deployments) in order.
- **Ignore** mutes incident notifications for one hour, one day, seven days or indefinitely. Events are still recorded. The scheduler reopens expired mutes without replaying old notifications.
- **Auto-resolution** closes open or in-progress incidents after the configured number of days without a matching event. Zero disables it. The scheduler checks every minute.

Grouping includes the stream, environment, severity, message, exception class, file and line. A change in one of these values can produce a new incident. The timeline shows the latest 100 actions. When retention or a purge removes the last occurrence, Logivelle also removes local history and ticket links. Remote tickets are unaffected.

## Connect a ticket service

![Connector configuration](images/tickets.png)

1. Set APP_URL to the HTTPS origin used by responders. The default trusted endpoints are https://api.github.com and https://gitlab.com. For other services set the complete list of allowed HTTPS bases on the Logivelle server and recreate the containers. Use exact URLs with no credentials, query strings or fragments.
2. As an instance administrator, open **Administration → Tickets**, confirm your password, select an application, provider and endpoint, then enter a dedicated service credential. One configuration is stored per application and provider. Saving again replaces it. Credentials are encrypted with APP_KEY. Saving does not create a test ticket.
3. In an application incident, choose a provider and confirm. Check the visibility of the target first. The external service receives the incident number, severity and a link containing the internal hostname and project ID. The raw message, trace, context and comments stay in Logivelle. The link still requires application access.

```dotenv
LOGIVELLE_TICKET_ENDPOINTS=https://api.github.com,https://gitlab.com,https://glpi.example.org,https://itop.example.org,https://hooks.example.org/logivelle
```

| Provider | Endpoint and credentials |
| --- | --- |
| GitHub | Use https://api.github.com or the GitHub Enterprise API base including /api/v3. Enter owner/repository and a repository-scoped token with Issues write access. Enable Issues on the repository. |
| GitLab | Use the instance root without /api/v4. Enter a numeric project ID or group/subgroup/project path. Use a project token with API scope and permission to create issues. |
| GLPI | Use the installation root without /apirest.php. Enable the legacy REST API. Provide App-Token and a user token with ticket creation rights. The connector opens and closes an API session. |
| iTop | Use the installation root without /webservices. Enable token authentication and REST access for core/create, class Incident. Supply the numeric organization and caller IDs. Custom models with additional mandatory fields may require a webhook adapter. |
| Webhook | Use the full endpoint URL and a Bearer token. The HTTPS receiver accepts a JSON POST with incident_id, title and description, plus an Idempotency-Key header. Return a JSON object with id and an optional same-host HTTPS url. |

[Preview a GitHub confirmation](images/issue-confirmation.png). If a connector changes while the confirmation is open, refresh the page and check the new destination before submitting.

The integration opens tickets manually. It does not synchronize status or automatically close remote tickets. A unique reservation limits creation to one ticket per incident and provider. A timeout may mean the ticket already exists. Verify the destination before allowing a retry. Only application or instance administrators can reset an uncertain reservation, or a pending one after five minutes. Removing a connector stops future creation and preserves existing links.
