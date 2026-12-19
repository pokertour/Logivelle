<x-frame>
<form action="/login" method="post" class="card mx-auto mt-24 max-w-sm space-y-5">
@csrf
<h1>Connexion</h1>
<flux:input name="email" type="email" label="Adresse e-mail" autocomplete="username" required autofocus/>
<flux:input name="password" type="password" label="Mot de passe" autocomplete="current-password" required/>
<button class="btn primary w-full">Se connecter</button>
</form>
</x-frame>
