<?php require_once __DIR__ . '/../../auth/guard.php'; ?>
<!-- Modal Transazioni Ricorrenti -->

<div class="modal modal-lg" id="VistaTransazioniRicorrenti" role = "dialog" data-bs-backdrop="static">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Elenco Transazioni Ricorrenti per &nbsp</h5><h5 class="modal-title" id="viewdesctransricorrenti" name="viewdesctransricorrenti"></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id = "dettagliotransazioniricorrenti"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Chiudi</button>
        <!--<button type="button" class="btn btn-primary">Save changes</button>-->
      </div>
    </div>
  </div>
</div>