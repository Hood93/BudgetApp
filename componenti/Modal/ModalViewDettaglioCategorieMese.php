<?php require_once __DIR__ . '/../../auth/guard.php'; ?>
<!-- Modal Dettaglio Categorie Mese -->
<div class="modal modal-lg" id="VistaDettaglioCategorieMese" role="dialog" data-bs-backdrop="static">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Elenco dettaglio per categoria &nbsp;</h5>
        <h5 class="modal-title" id="viewcategoriadettaglio" name="viewcategoriadettaglio"></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="dettagliocategoriemese"></div>
        <div id="amexactions" class="mt-3" hidden>
          <div id="amexselector" class="mb-3" hidden>
            <label class="form-label" for="amextransaction">Seleziona l'addebito Amex</label>
            <select class="form-select" id="amextransaction"></select>
          </div>
          <button type="button" id="insertamex" class="btn btn-outline-secondary insertamex mb-3 me-2" style="color: var(--ba-ink);" title="Aggiungi spesa Amex" aria-label="Aggiungi spesa Amex" disabled><i class="fa-solid fa-circle-plus fa-lg" aria-hidden="true"></i></button>
          <button type="button" id="dettamex" class="btn btn-outline-secondary dettamex mb-3" style="color: var(--ba-ink);" title="Dettaglio spese Amex" aria-label="Dettaglio spese Amex" aria-controls="dettaglioamex" aria-expanded="false" disabled><i class="fa-solid fa-circle-info fa-lg" aria-hidden="true"></i></button>
        </div>
        <div id="dettaglioamex" aria-live="polite" hidden></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Chiudi</button>
      </div>
    </div>
  </div>
</div>

<script>
  $(function() {
    const $modal = $('#VistaDettaglioCategorieMese');
    const $categoryDetail = $('#dettagliocategoriemese');
    const $actions = $('#amexactions');
    const $selector = $('#amexselector');
    const $transaction = $('#amextransaction');
    const $insert = $('#insertamex');
    const $info = $('#dettamex');
    const $amexDetail = $('#dettaglioamex');
    const categoryModal = bootstrap.Modal.getOrCreateInstance($modal[0]);
    let categoryVersion = 0;
    let amexVersion = 0;

    function clearAmexDetail() {
      ++amexVersion;
      $amexDetail.prop('hidden', true).empty();
      $info.attr('aria-expanded', 'false');
    }

    function resetCategory() {
      ++categoryVersion;
      clearAmexDetail();
      $categoryDetail.empty();
      $actions.prop('hidden', true);
      $selector.prop('hidden', true);
      $transaction.empty();
      $insert.add($info).prop('disabled', true);
    }

    function selectedTransaction() {
      const id = String($transaction.val() || '');
      return /^[1-9][0-9]*$/.test(id) ? id : '';
    }

    function updateActions() {
      $insert.add($info).prop('disabled', !selectedTransaction());
    }

    function configureAmexActions() {
      const ids = new Set();
      $categoryDetail.find('tr[data-budget-id]').each(function() {
        const $row = $(this);
        const id = String($row.attr('data-budget-id') || '');
        if (!/^[1-9][0-9]*$/.test(id) || ids.has(id)) return;
        ids.add(id);
        const $cells = $row.children('td');
        const label = [$cells.eq(0).text().trim(), $cells.eq(1).text().trim(), $cells.eq(3).text().trim()].join(' · ');
        $transaction.append($('<option>', { value: id, text: label }));
      });
      if (!ids.size) return;
      if (ids.size > 1) {
        $transaction.prepend($('<option>', { value: '', text: 'Scegli un addebito' })).val('');
        $selector.prop('hidden', false);
      } else {
        $transaction.val(Array.from(ids)[0]);
      }
      $actions.prop('hidden', false);
      updateActions();
    }

    function loadAmexDetail() {
      const id = selectedTransaction();
      if (!id) return;
      const version = ++amexVersion;
      $amexDetail.prop('hidden', false).text('Caricamento spese Amex...');
      $info.attr('aria-expanded', 'true');
      $.ajax({
        type: 'POST',
        url: './php/preleva_dati_dettagliotransamex.php',
        data: { ajax: 1, idtransamex: id },
        success: function(response) {
          if (version === amexVersion) $amexDetail.html(response);
        },
        error: function() {
          if (version === amexVersion) $amexDetail.text('Impossibile caricare le spese Amex. Riprova.');
        }
      });
    }

    // Called by the buttons in the annual category report.
    window.Dettaglio = function(button) {
      const $button = $(button);
      const categoria = String($button.attr('data-categoria') || '');
      const mese = String($button.attr('data-mese') || '');
      const anno = String($button.attr('data-anno') || '');
      if (!categoria || !mese || !anno) return;
      resetCategory();
      const version = categoryVersion;
      $('#viewcategoriadettaglio').text(categoria);
      $categoryDetail.text('Caricamento dettaglio...');
      categoryModal.show();
      $.ajax({
        type: 'POST',
        url: './php/preleva_dati_dettagliocategoriemese.php',
        data: { ajax: 1, categoria: categoria, mese: mese, anno: anno },
        success: function(response) {
          if (version !== categoryVersion) return;
          $categoryDetail.html(response);
          if (categoria === 'Cdc') configureAmexActions();
        },
        error: function() {
          if (version === categoryVersion) $categoryDetail.text('Impossibile caricare il dettaglio.');
        }
      });
    };

    $transaction.on('change', function() {
      const wasOpen = !$amexDetail.prop('hidden');
      clearAmexDetail();
      updateActions();
      if (wasOpen && selectedTransaction()) loadAmexDetail();
    });

    $info.on('click', function() {
      if ($amexDetail.prop('hidden')) loadAmexDetail();
      else clearAmexDetail();
    });

    $insert.on('click', function() {
      const id = selectedTransaction();
      if (!id) return;
      $('#idtransamex').val(id);
      categoryModal.hide();
      bootstrap.Modal.getOrCreateInstance(document.getElementById('ModalInsertAmex')).show();
    });

    $modal[0].addEventListener('hidden.bs.modal', resetCategory);
  });
</script>
