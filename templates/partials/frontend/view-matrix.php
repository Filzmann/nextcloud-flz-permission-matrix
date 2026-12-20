
    <section id="pm-view-matrix" class="pm-view" role="tabpanel" aria-labelledby="pm-tab-matrix" hidden>
        <div class="pm-filters">
            <label>Gruppenansicht
                <select id="pm-group-mode">
                    <option value="teams">Teams</option>
                    <option value="summary" selected>Gruppenfamilien</option>
                    <option value="raw">Rohgruppen</option>
                </select>
            </label>
            <label>App <input id="pm-filter-app" type="search"></label>
            <label>Gruppe <select id="pm-filter-group"></select></label>
            <label>Status <select id="pm-filter-status"></select></label>
            <label>Detailabdeckung
                <select id="pm-filter-coverage">
                    <option value="">Alle</option>
                    <option value="IMPLEMENTED">Vollständig</option>
                    <option value="PARTIAL">Teilweise</option>
                    <option value="UNSUPPORTED">Kein Detailadapter</option>
                    <option value="UNKNOWN">Unklar</option>
                </select>
            </label>
            <label>Text <input id="pm-filter-text" type="search"></label>
            <button type="button" id="pm-reset-filters">Filter zurücksetzen</button>
        </div>
        <div id="pm-matrix"></div>
    </section>
