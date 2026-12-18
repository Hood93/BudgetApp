<?php require_once __DIR__ . '/../../auth/guard.php'; ?>
<div class="modal fade" id="ModalInsertAmex" role="dialog">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Inserisci Dettaglio Amex</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"></button>
      </div>
      <form id="formInsertAmex" method="POST">
        <div class="modal-body">
          <input type="hidden" name="idtransamex" id="idtransamex">
          <div class="form-group">
            <label for="newdescrizioneamex">Descrizione</label>
            <input type="text" name="newdescrizioneamex" id="newdescrizioneamex" class="form-control" placeholder="Inserire Descrizione">
          </div>
          <div class="form-group">
            <label for="newimportoamex">Importo</label>
            <input type="number" step="0.01" required name="newimportoamex" id="newimportoamex" class="form-control" placeholder="Inserire Importo" value="0">
          </div>
          <div class="form-group">
            <label for="newtipocartaamex">Tipo Carta</label>
            <input type="text" name="newtipocartaamex" id="newtipocartaamex" class="form-control" placeholder="Inserire Tipo Carta" value="">
          </div>
          <p id="insertAmexError" class="text-danger mt-3 mb-0" role="alert" hidden></p>
        </div>
        <div class="modal-footer">
          <button type="button" id="closebtndettamex" class="btn btn-secondary closebtndettamex" data-bs-dismiss="modal">Chiudi</button>
          <button type="submit" id="savebtndettamex" class="btn btn-dark savebtndettamex">Salva</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  $(function() {
    const $form = $('#formInsertAmex');
    const $error = $('#insertAmexError');
    const $save = $('#savebtndettamex');

    $form.on('submit', function(event) {
      event.preventDefault();
      if ($save.prop('disabled')) return;
      const id = String($('#idtransamex').val() || '');
      if (!/^[1-9][0-9]*$/.test(id)) {
        $error.text('Addebito Amex non valido. Selezionalo di nuovo.').prop('hidden', false);
        return;
      }
      $error.prop('hidden', true).empty();
      $save.prop('disabled', true);
      $.ajax({
        type: 'POST',
        url: './php/insupddettamex.php',
        data: {
          ajax: 1,
          idtransamex: id,
          descrizioneamex: $('#newdescrizioneamex').val(),
          importoamex: $('#newimportoamex').val(),
          newtipocartaamex: $('#newtipocartaamex').val()
        },
        success: function() {
          $form[0].reset();
          $('#closebtndettamex').click();
        },
        error: function() {
          $error.text('Impossibile salvare la spesa Amex. Riprova.').prop('hidden', false);
        },
        complete: function() {
          $save.prop('disabled', false);
        }
      });
    });

    document.getElementById('ModalInsertAmex').addEventListener('hidden.bs.modal', function() {
      $error.prop('hidden', true).empty();
    });
  });
</script>
