<details class="space-y-3" wire:ignore.self>
<summary>{{ __('Docker access with systemd') }}</summary>
<p class="muted">{{ __('Install the Docker CLI first. Prefer a restricted proxy. The direct socket grants root-equivalent access to the agent on a rootful Docker host.') }}</p>
<x-snippet :label="__('Check the socket group and edit the service')" code="command -v docker
stat -c '%A %U:%G %n' /var/run/docker.sock
sudo systemctl edit logivelle-agent.service"/>
<x-snippet :label="__('Paste in the editor only if the socket group is docker')" code="[Service]
Environment=DOCKER_HOST=unix:///var/run/docker.sock
SupplementaryGroups=docker"/>
<x-snippet :label="__('Save, reload and verify')" code="sudo systemctl daemon-reload
sudo systemctl restart logivelle-agent
sudo systemctl is-active logivelle-agent
sudo journalctl -u logivelle-agent -n 30 --no-pager"/>
<p class="muted">{{ __('After sync, enable Docker and associate the containers you want to collect.') }}</p>
</details>
