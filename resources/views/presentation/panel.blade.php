@if(\App\Presentation\Reset::enabled())
    <section style="padding:16px;border:1px solid #d2bd8a;background:#fcf6e8;border-radius:12px;margin:16px 0;color:#503b17">
        <h2>Présentation DÉMO</h2>
        <p>Les scénarios sont fictifs. Ces actions effacent exclusivement la base et les fichiers de cette instance DÉMO. Vous devrez vous reconnecter.</p>
        <form method="POST" action="{{ route('presentation.reset') }}" style="display:flex;gap:8px;flex-wrap:wrap" onsubmit="return confirm('Effacer définitivement les données de cette instance de démonstration ?')">
            @csrf
            <button type="submit" name="mode" value="reload" style="padding:10px;border:1px solid #173654;background:#173654;color:white;border-radius:6px">Réinitialiser la démonstration</button>
            <button type="submit" name="mode" value="empty" style="padding:10px;border:1px solid #a23c2b;color:#a23c2b;background:white;border-radius:6px">Vider les données DÉMO</button>
        </form>
    </section>
@endif
