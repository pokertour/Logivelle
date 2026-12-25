@php
$bootstrap = <<<'BASH'
set -eu
umask 077
mkdir logivelle-install
cd logivelle-install
base=https://raw.githubusercontent.com/pokertour/Logivelle-Agent/v0.15.0
wget -O install.sh "$base/install.sh"
sh install.sh --prepare __URL__
read -rsp "Agent key: " key </dev/tty
echo
test -n "$key"
printf "%s\n" "$key" > agent.key
unset key
BASH;
$linux = <<<'BASH'
set -e
sudo apt-get update
sudo apt-get install -y python3-yaml python3-cryptography openssl wget
BASH;
$service = <<<'BASH'
sudo sh install.sh
unlink agent.key
sudo systemctl is-active logivelle-agent
BASH;
$docker = <<<'BASH'
for file in compose.yaml compose.docker.yaml docker-read.cfg; do
    wget -O "$file" "$base/$file"
done
export DOCKER_GID=$(stat -c '%g' /var/run/docker.sock)
sudo chown 10001:10001 config.yml agent.key
sudo chmod 0400 config.yml agent.key
docker compose -f compose.yaml -f compose.docker.yaml up -d
BASH;
$command=fn($script)=>"bash -c ".escapeshellarg(str_replace('__URL__',escapeshellarg(rtrim(config('app.url'),'/')),$script));
@endphp
<details wire:ignore.self class="space-y-3" @if(session('agent_key')) open @endif>
<summary><flux:icon.command-line class="inline size-4"/> {{ __('Install on a new host') }}</summary>
<p class="muted">{{ __('Register the agent first. Paste its key at the hidden prompt, then enable inputs and assign streams here.') }}</p>
<p>{{ __('Server URL') }} · <code>{{ config('app.url') }}</code></p>
<div x-data="{docker:false}" class="space-y-3">
<div class="flex flex-wrap gap-2">
<button class="btn" :class="!docker && 'primary'" type="button" :aria-pressed="!docker" @click="docker=false">Debian / Ubuntu</button>
<button class="btn" :class="docker && 'primary'" type="button" :aria-pressed="docker" @click="docker=true">Docker Compose</button>
</div>
<div x-show="!docker" class="space-y-3">
<x-snippet label="Bash · systemd" :code='$command($linux."\n".$bootstrap."\n".$service)'/>
@include('account.docker-systemd')
<details><summary>{{ __('Optional journal access') }}</summary>
<p class="muted">{{ __('This grants access to the system journal. Run only if authorized.') }}</p>
<x-snippet label="Journald" code="sudo usermod -aG systemd-journal logivelle-agent && sudo systemctl restart logivelle-agent"/>
</details>
</div>
<div x-cloak x-show="docker">
<p class="muted">{{ __('Requires Bash, Python 3, wget, sudo and rootful Docker Compose. Installs the private Docker discovery proxy.') }}</p>
<x-snippet label="Bash · Docker Compose" :code='$command($bootstrap."\n".$docker)'/>
</div>
</div>
<p class="muted">{{ __('To remove an old Linux service while keeping settings and queued logs, run') }} <code>sudo sh install.sh --cleanup</code></p>
</details>
