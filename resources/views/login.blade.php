<x-frame>
<main class="login">
<section class="art">
<x-brand/>
<div><p class="eyebrow">Surveillance applicative</p>
<h1>Vos applications,<br>en un coup d’œil.</h1>
<p>Centralisez vos journaux et suivez chaque erreur, du premier signal à sa résolution.</p></div>
<svg viewBox="0 0 640 300" aria-hidden="true">
@for($i=0;$i<26;$i++)
<path d="M-10 {{ 95+6*$i }} C180 {{ 280+2*$i }} 300 {{ -120+7*$i }} 470 {{ 95+5*$i }} S650 {{ 80+5*$i }} 760 20" fill="none" stroke="{{ $i===9?'#24f5cc':'#a893ff' }}" opacity="{{ $i===9?1:0.65 }}" stroke-width="{{ $i===9?3:1 }}"/>
@endfor
<circle cx="470" cy="140" r="8" fill="#24f5cc"/>
</svg>
</section>
<form action="/login" method="post" class="space-y-6">
@csrf
<div class="lg:hidden"><x-brand/></div>
<h1>Connexion</h1>
<p class="muted">Accédez à votre espace Logivelle.</p>
<flux:input name="email" type="email" label="Adresse e-mail" autocomplete="username" required autofocus/>
<flux:input name="password" type="password" label="Mot de passe" autocomplete="current-password" required viewable/>
<button class="btn primary w-full">Se connecter <flux:icon.arrow-right class="size-4"/></button>
</form>
</main>
</x-frame>
