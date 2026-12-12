<div class="pwa-controls">
    <button class="btn btn-sm btn-ghost pwa-install-button" id="pwaInstallButton" type="button">Install App</button>
    <?php if (($_SESSION['role'] ?? '') === 'resident'): ?>
    <button class="btn btn-sm btn-ghost pwa-push-button" id="pwaPushButton" type="button" hidden>Enable Alerts</button>
    <?php endif; ?>
    <div class="pwa-install-backdrop" id="pwaInstallBackdrop" hidden>
        <section class="pwa-install-dialog" role="dialog" aria-modal="true" aria-labelledby="pwaInstallTitle">
            <button class="icon-btn pwa-install-close" id="pwaInstallClose" type="button" aria-label="Close install instructions">&times;</button>
            <h2 id="pwaInstallTitle">Install MatiSafe</h2>
            <p>Add MatiSafe to your home screen for a full-screen app experience.</p>
            <ul>
                <li><strong>Android / desktop:</strong> use your browser menu and choose <em>Install app</em> or <em>Add to Home Screen</em>.</li>
                <li><strong>iPhone / iPad:</strong> open this page in Safari, tap <em>Share</em>, then <em>Add to Home Screen</em>.</li>
            </ul>
            <p class="muted small">Installation and offline support require HTTPS. Localhost is supported for development.</p>
        </section>
    </div>
</div>
