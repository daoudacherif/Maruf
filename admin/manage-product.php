<?php 
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');

include('includes/dbconnection.php');

if (empty($_SESSION['imsaid'])) {
    header('location:logout.php');
    exit;
}

if (isset($_GET['delid'])) {
    $delid = intval($_GET['delid']);
    $q = mysqli_query($con, "UPDATE tblproducts SET Status = 0 WHERE ID = $delid");
    echo $q ? "<script>alert('Produit désactivé');</script>" : "<script>alert('Erreur');</script>";
    echo "<script>window.location.href='manage-product.php';</script>"; exit;
}
if (isset($_GET['actid'])) {
    $actid = intval($_GET['actid']);
    $q = mysqli_query($con, "UPDATE tblproducts SET Status = 1 WHERE ID = $actid");
    echo $q ? "<script>alert('Produit activé');</script>" : "<script>alert('Erreur');</script>";
    echo "<script>window.location.href='manage-product.php';</script>"; exit;
}
if (isset($_GET['deleteid'])) {
    $deleteid = intval($_GET['deleteid']);
    if ($stmt = mysqli_prepare($con, "DELETE FROM tblproducts WHERE ID = ?")) {
        mysqli_stmt_bind_param($stmt, 'i', $deleteid);
        echo mysqli_stmt_execute($stmt) ? "<script>alert('Supprimé');</script>" : "<script>alert('Erreur');</script>";
        mysqli_stmt_close($stmt);
    }
    echo "<script>window.location.href='manage-product.php';</script>"; exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(function_exists('random_bytes') ? random_bytes(32) : openssl_random_pseudo_bytes(32));
}

$dateFrom  = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$dateTo    = isset($_GET['date_to'])   ? trim($_GET['date_to'])   : '';
// Dates validées (elles sont injectées dans le SQL plus bas)
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   $dateTo   = '';
$hasPeriod = !empty($dateFrom) || !empty($dateTo);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Gestion des Articles</title>
  <?php include_once('includes/cs.php'); ?>
  <?php include_once('includes/responsive.php'); ?>
  <style>
    .text-danger{color:#d9534f;} .text-warning{color:#e67e22;} .btn-action{margin:2px;}
    .inline-edit{border:1px solid #ccc;border-radius:3px;padding:2px 5px;transition:border-color .2s;}
    .inline-edit:focus{border-color:#5bc0de;box-shadow:0 0 4px rgba(91,192,222,.5);outline:none;}
    .inline-edit.loading{background-image:linear-gradient(90deg,rgba(0,0,0,.06),rgba(0,0,0,.12),rgba(0,0,0,.06));background-size:200% 100%;animation:shimmer 1s infinite;}
    @keyframes shimmer{0%{background-position:0 0}100%{background-position:200% 0}}
    #rectif-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9998;align-items:center;justify-content:center;}
    #rectif-overlay.open{display:flex;}
    #rectif-box{background:#fff;border-radius:8px;box-shadow:0 8px 32px rgba(0,0,0,.3);padding:28px 32px;width:500px;max-width:96vw;z-index:9999;position:relative;}
    #rectif-box h3{margin:0 0 6px;font-size:17px;color:#1F3864;border-bottom:2px solid #2E75B6;padding-bottom:8px;}
    .r-product{font-weight:bold;color:#C55A11;margin-bottom:16px;font-size:14px;}
    .r-row{display:flex;align-items:center;gap:10px;margin-bottom:12px;}
    .r-row label{width:180px;font-size:13px;font-weight:bold;flex-shrink:0;}
    .r-row input,.r-row select{flex:1;padding:5px 8px;border:1px solid #ccc;border-radius:4px;font-size:13px;}
    .r-info{background:#fffacd;border:1px solid #e6d800;border-radius:5px;padding:10px 14px;margin-bottom:14px;font-size:12px;color:#555;}
    .r-preview{background:#e8f5e9;border:1px solid #4caf50;border-radius:5px;padding:10px 14px;margin-bottom:16px;font-size:13px;display:none;}
    .r-preview.show{display:block;}
    .r-btns{display:flex;gap:10px;justify-content:flex-end;}
    #rectif-box .xbtn{position:absolute;top:12px;right:14px;background:none;border:none;font-size:20px;cursor:pointer;color:#888;}
    .period-badge{display:inline-block;background:#d4edda;border:1px solid #28a745;color:#155724;border-radius:4px;padding:4px 10px;font-size:12px;margin-top:8px;}
  </style>
  <script>
    window.CSRF_TOKEN="<?= htmlspecialchars($_SESSION['csrf_token'],ENT_QUOTES,'UTF-8') ?>";
    window.DATE_FROM="<?= htmlspecialchars($dateFrom) ?>";
    window.DATE_TO="<?= htmlspecialchars($dateTo) ?>";
    window.HAS_PERIOD=<?= $hasPeriod?'true':'false' ?>;
  </script>
</head>
<body>
<?php include_once('includes/header.php'); ?>
<?php include_once('includes/sidebar.php'); ?>
<div id="content">
  <div id="content-header">
    <div id="breadcrumb">
      <a href="dashboard.php" class="tip-bottom"><i class="icon-home"></i> Accueil</a>
      <strong>Gestion des Articles</strong>
    </div>
    <h1>Gestion des Articles</h1>
  </div>
  <div class="container-fluid">
    <hr>
    <!-- Filtre période -->
    <div class="row-fluid" style="margin-bottom:10px;">
      <div class="span12">
        <div style="padding:10px;background:#f9f9f9;border:1px solid #ddd;border-radius:4px;">
          <form method="GET" id="periodForm" style="display:inline;">
            <strong><i class="icon-filter"></i> Filtrer par période pour rectification :</strong>&nbsp;
            <label style="font-weight:normal;">Du</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" style="padding:3px 6px;border:1px solid #ccc;border-radius:3px;margin:0 4px;">
            <label style="font-weight:normal;">au</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" style="padding:3px 6px;border:1px solid #ccc;border-radius:3px;margin:0 4px;">
            <button type="submit" class="btn btn-success btn-small"><i class="icon-ok"></i> Appliquer</button>
            <?php if($hasPeriod): ?>
              <a href="manage-product.php" class="btn btn-default btn-small" style="margin-left:4px;"><i class="icon-remove"></i> Effacer</a>
            <?php endif; ?>
          </form>
          <?php if($hasPeriod): ?>
            <div class="period-badge">
              <i class="icon-info-sign"></i> Période active :
              <?php if(!empty($dateFrom)): ?>Du <?= date('d/m/Y',strtotime($dateFrom)) ?><?php endif; ?>
              <?php if(!empty($dateTo)): ?><?= !empty($dateFrom)?' au ':'Jusqu\'au ' ?><?= date('d/m/Y',strtotime($dateTo)) ?><?php endif; ?>
              — Le bouton <strong>🔧 Rectifier</strong> ajuste le stock sur cette période.
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div class="row-fluid">
      <div class="span12">
        <div class="widget-box">
          <div class="widget-title">
            <span class="icon"><i class="icon-th"></i></span>
            <h5>Gestion des Articles</h5>
            <span class="icon">
              <a href="add-product.php" class="btn btn-mini btn-success" style="margin:5px;"><i class="icon-plus"></i> Ajouter</a>
            </span>
          </div>
          <div class="widget-content nopadding">
            <table class="table table-bordered data-table">
              <thead>
                <tr>
                  <th>N°</th><th>Nom</th><th>Catégorie</th><th>Modèle</th>
                  <th><?= $hasPeriod?'Stock Initial *':'Stock actuel' ?></th>
                  <th>Vendus<?= $hasPeriod?' *':'' ?></th>
                  <th>Retournés<?= $hasPeriod?' *':'' ?></th>
                  <th>Stock <?= $hasPeriod?'Période':'Restant' ?></th>
                  <th>Prix</th><th>Statut</th><th>Actions</th>
                </tr>
                <?php if($hasPeriod): ?>
                <tr><th colspan="11" style="background:#fffacd;text-align:center;font-size:11px;padding:4px;">
                  <i class="icon-info-sign"></i> * Colonnes calculées sur la période sélectionnée
                </th></tr>
                <?php endif; ?>
              </thead>
              <tbody>
<?php
// ── Calcul des filtres dates ──────────────────────────────────
$cartDateFilter=$creditDateFilter=$retDateFilter=$arrDateFilter="";
$cartAfter=$creditAfter=$retAfter=$arrAfter="";

if(!empty($dateFrom)&&!empty($dateTo)){
    $cartDateFilter  =" AND cart.CartDate BETWEEN '$dateFrom 00:00:00' AND '$dateTo 23:59:59'";
    $creditDateFilter=" AND cc.CartDate BETWEEN '$dateFrom 00:00:00' AND '$dateTo 23:59:59'";
    $retDateFilter   =" AND r.ReturnDate BETWEEN '$dateFrom' AND '$dateTo'";
    $arrDateFilter   =" AND arr.ArrivalDate BETWEEN '$dateFrom' AND '$dateTo'";
}elseif(!empty($dateFrom)){
    $cartDateFilter  =" AND cart.CartDate >= '$dateFrom 00:00:00'";
    $creditDateFilter=" AND cc.CartDate >= '$dateFrom 00:00:00'";
    $retDateFilter   =" AND r.ReturnDate >= '$dateFrom'";
    $arrDateFilter   =" AND arr.ArrivalDate >= '$dateFrom'";
}elseif(!empty($dateTo)){
    $cartDateFilter  =" AND cart.CartDate <= '$dateTo 23:59:59'";
    $creditDateFilter=" AND cc.CartDate <= '$dateTo 23:59:59'";
    $retDateFilter   =" AND r.ReturnDate <= '$dateTo'";
    $arrDateFilter   =" AND arr.ArrivalDate <= '$dateTo'";
}
if(empty($dateTo)){
    // Sans date de fin : on affiche le stock réel (aucune reconstitution)
    $cartAfter=$creditAfter=$retAfter=$arrAfter=" AND 1=0";
}else{
    $cartAfter  =" AND CartDate > '$dateTo 23:59:59'";
    $creditAfter=" AND CartDate > '$dateTo 23:59:59'";
    $retAfter   =" AND ReturnDate > '$dateTo'";
    $arrAfter   =" AND ArrivalDate > '$dateTo'";
}

$sql="
  SELECT p.ID AS pid, p.ProductName,
    COALESCE(c.CategoryName,'N/A') AS CategoryName,
    p.ModelNumber, p.Stock AS stock_reel, p.Price, p.Status,
    (
      p.Stock
      - COALESCE((SELECT SUM(Quantity) FROM tblproductarrivals WHERE ProductID=p.ID $arrAfter),0)
      + COALESCE((SELECT SUM(ProductQty) FROM tblcart WHERE ProductId=p.ID AND IsCheckOut=1 $cartAfter),0)
      + COALESCE((SELECT SUM(ProductQty) FROM tblcreditcart WHERE ProductId=p.ID AND IsCheckOut=1 $creditAfter),0)
      - COALESCE((SELECT SUM(Quantity) FROM tblreturns WHERE ProductID=p.ID $retAfter),0)
    ) AS current_stock,
    COALESCE((SELECT SUM(ProductQty) FROM tblcart cart WHERE cart.ProductId=p.ID AND cart.IsCheckOut=1 $cartDateFilter),0)
    +COALESCE((SELECT SUM(ProductQty) FROM tblcreditcart cc WHERE cc.ProductId=p.ID AND cc.IsCheckOut=1 $creditDateFilter),0)
      AS sold_qty,
    COALESCE((SELECT SUM(Quantity) FROM tblreturns r WHERE r.ProductID=p.ID $retDateFilter),0) AS returned_qty,
    COALESCE((SELECT SUM(Quantity) FROM tblproductarrivals arr WHERE arr.ProductID=p.ID $arrDateFilter),0) AS arrivals_qty
  FROM tblproducts p
  LEFT JOIN tblcategory c ON c.ID=p.CatID
  ORDER BY p.ID DESC
";
$ret=mysqli_query($con,$sql) or die('SQL error: '.mysqli_error($con));

$cnt=1;
while($row=mysqli_fetch_assoc($ret)):
    $cur      = floatval($row['current_stock']);
    $sold     = floatval($row['sold_qty']);
    $returned = floatval($row['returned_qty']);
    $arrivals = floatval($row['arrivals_qty']);
    $initial  = $cur + $sold - $returned - $arrivals;
    $cls      = $cur<=0?'text-danger':($cur<=5?'text-warning':'');
    $statusLabel = $row['Status']==1
        ?'<span class="label label-success">Actif</span>'
        :'<span class="label label-important">Inactif</span>';
?>
<tr data-pid="<?=intval($row['pid'])?>" data-name="<?=htmlspecialchars($row['ProductName'],ENT_QUOTES)?>"
    data-sold="<?=$sold?>" data-returned="<?=$returned?>" data-arrivals="<?=$arrivals?>" data-current="<?=$cur?>">
  <td><?=$cnt?></td>
  <td><?=htmlspecialchars($row['ProductName'])?></td>
  <td><?=htmlspecialchars($row['CategoryName'])?></td>
  <td><?=htmlspecialchars($row['ModelNumber'])?></td>
  <td>
    <?php if($hasPeriod): ?>
      <strong><?=number_format($initial,2,',',' ')?></strong>
    <?php else: ?>
      <strong><?=number_format(floatval($row['stock_reel']),2,',',' ')?></strong>
    <?php endif; ?>
  </td>
  <td><?=number_format($sold,2,',',' ')?></td>
  <td><?=number_format($returned,2,',',' ')?></td>
  <td class="remaining-cell <?=$cls?>"><?=$cur<=0?'Épuisé':number_format($cur,2,',',' ')?></td>
  <td>
    <input type="text" class="inline-edit price-input"
           value="<?=number_format((float)$row['Price'],2,'.','')?>"
           data-id="<?=intval($row['pid'])?>" data-field="Price"
           style="width:90px;text-align:right" inputmode="decimal"/>
  </td>
  <td class="center"><?=$statusLabel?></td>
  <td class="center">
    <a href="editproducts.php?editid=<?=$row['pid']?>" class="btn btn-mini btn-info btn-action" title="Éditer"><i class="icon-edit"></i></a>
    <?php if($row['Status']==1): ?>
      <a href="manage-product.php?delid=<?=$row['pid']?>" onclick="return confirm('Désactiver ?')" class="btn btn-mini btn-danger btn-action" title="Désactiver"><i class="icon-ban-circle"></i></a>
    <?php else: ?>
      <a href="manage-product.php?actid=<?=$row['pid']?>" onclick="return confirm('Activer ?')" class="btn btn-mini btn-success btn-action" title="Activer"><i class="icon-ok-circle"></i></a>
    <?php endif; ?>
    <a href="manage-product.php?deleteid=<?=$row['pid']?>" onclick="return confirm('Supprimer définitivement ?')" class="btn btn-mini btn-warning btn-action" title="Supprimer"><i class="icon-trash"></i></a>
    <button type="button" class="btn btn-mini btn-rectif btn-action"
            style="background:#8e44ad;color:#fff;border-color:#7d3c98;"
            data-pid="<?=intval($row['pid'])?>"
            data-name="<?=htmlspecialchars($row['ProductName'],ENT_QUOTES)?>"
            data-current="<?=$cur?>"
            title="<?=$hasPeriod?'Rectifier le stock sur la période':'Rectifier le stock'?>">
      <i class="icon-wrench"></i> Rectifier
    </button>
  </td>
</tr>
<?php $cnt++; endwhile; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════ MODALE RECTIFICATION ══════════════════ -->
<div id="rectif-overlay">
  <div id="rectif-box">
    <button class="xbtn" id="r-close">✕</button>
    <h3>🔧 Rectification de stock</h3>
    <div class="r-product" id="r-name"></div>

    <div class="r-info" id="r-period-info" style="display:none;">
      <strong>📅 Période active :</strong> <span id="r-period-label"></span><br>
      <span style="font-size:11px;">Le mouvement sera daté à la fin de la période.
      Cela corrige le stock calculé sans altérer l'historique existant.</span>
    </div>

    <div class="r-row">
      <label>Stock affiché (période) :</label>
      <span id="r-stock-actuel" style="font-size:15px;font-weight:bold;color:#2e7d32;"></span>
    </div>
    <div class="r-row">
      <label>Stock correct souhaité :</label>
      <input type="number" id="r-new-stock" min="0" step="0.01" placeholder="ex : 1.5" style="width:110px;">
    </div>
    <div class="r-row">
      <label>Motif :</label>
      <select id="r-reason-sel">
        <option value="">-- Choisir --</option>
        <option value="Erreur de saisie corrigée">Erreur de saisie</option>
        <option value="Casse / perte constatée">Casse / perte</option>
        <option value="Vol constaté">Vol constaté</option>
        <option value="Inventaire physique">Inventaire physique</option>
        <option value="Correction de période">Correction de période</option>
        <option value="autre">Autre (préciser)…</option>
      </select>
    </div>
    <div class="r-row" id="r-other-row" style="display:none;">
      <label>Préciser :</label>
      <input type="text" id="r-other" placeholder="Motif libre…" maxlength="200">
    </div>
    <div class="r-row">
      <label>Date du mouvement :</label>
      <input type="date" id="r-date" style="width:170px;">
    </div>

    <div class="r-preview" id="r-preview">
      <strong>Aperçu :</strong><br>
      Stock affiché : <strong id="p-avant"></strong> →
      Stock souhaité : <strong id="p-apres"></strong><br>
      Mouvement : <strong id="p-mv" style="color:#2e7d32;"></strong>
    </div>

    <div class="r-btns">
      <button class="btn btn-default" id="r-cancel">Annuler</button>
      <button class="btn btn-primary" id="r-submit" disabled>
        <i class="icon-ok"></i> Valider
      </button>
    </div>
  </div>
</div>

<?php include_once('includes/footer.php'); ?>

<script src="js/jquery.min.js"></script>
<script src="js/jquery.ui.custom.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/jquery.uniform.js"></script>
<script src="js/select2.min.js"></script>
<script src="js/jquery.dataTables.min.js"></script>
<script src="js/matrix.js"></script>
<script src="js/matrix.tables.js"></script>
<script>
(function($){
  'use strict';

  /* ── DataTable ── */
  $(function(){
    var $t=$('.data-table');
    /* Table deja initialisee par matrix.tables.js : on la detruit avant de la recreer */
    try{ if($.fn.DataTable&&$.fn.DataTable.isDataTable&&$.fn.DataTable.isDataTable($t)){ $t.DataTable().destroy(); } }catch(e){}
    $t.dataTable({
      destroy:true, bDestroy:true, pageLength:100, iDisplayLength:100,
      lengthMenu:[[50,100,250,-1],[50,100,250,'Tous']],
      aLengthMenu:[[50,100,250,-1],[50,100,250,'Tous']],
      order:[[0,'asc']], aaSorting:[[0,'asc']],
      language:{url:'//cdn.datatables.net/plug-ins/1.10.24/i18n/French.json'}
    });
    $('.tip-top').tooltip({placement:'top'});
  });

  /* ── Édition inline (Stock global & Prix) ── */
  function postUpdate($inp){
    var id=$inp.data('id'), field=$inp.data('field'), value=$.trim($inp.val());
    $inp.prop('disabled',true).addClass('loading');
    return $.ajax({
      url:'update-product.php', type:'POST', dataType:'json', cache:false,
      data:{action:'inline_update',id:id,field:field,value:value,csrf:window.CSRF_TOKEN}
    }).done(function(resp){
      if(!resp||!resp.ok){alert(resp&&resp.msg?resp.msg:'Mise à jour échouée');return;}
      if(field==='Price'){
        $inp.val(Number(resp.value).toFixed(2));
        $inp.data('orig',$inp.val());
      }else{
        $inp.val(parseFloat(resp.value).toFixed(2));
        var $row=$inp.closest('tr');
        var init=parseFloat($inp.val())||0;
        var s=parseFloat($row.data('sold'))||0;
        var r=parseFloat($row.data('returned'))||0;
        var a=parseFloat($row.data('arrivals'))||0;
        var cur=Math.max(0,init-s+r+a);
        $row.find('.remaining-cell')
          .removeClass('text-danger text-warning')
          .addClass(cur<=0?'text-danger':cur<=5?'text-warning':'')
          .text(cur<=0?'Épuisé':parseFloat(cur).toFixed(2));
        $row.data('current',cur);
      }
    }).fail(function(xhr){alert('Erreur réseau: '+xhr.status+' '+xhr.statusText);})
    .always(function(){$inp.prop('disabled',false).removeClass('loading');});
  }
  $('.inline-edit').each(function(){$(this).data('orig',$.trim($(this).val()));});
  $(document).on('keydown','.inline-edit',function(e){
    if(e.which!==13&&e.keyCode!==13)return;
    e.preventDefault();
    var $inp=$(this), field=$inp.data('field'), v=$.trim($inp.val());
    var ok=/^\d+([.,]\d+)?$/.test(v);
    if(!ok){alert('Valeur invalide — entrez un nombre positif (ex: 2,50)');return;}
    if(v!==String($inp.data('orig'))) postUpdate($inp);
  });
  $(document).on('blur','.inline-edit',function(){
    var $inp=$(this), v=$.trim($inp.val()), field=$inp.data('field');
    var ok=/^\d+([.,]\d+)?$/.test(v);
    if(ok && v!==String($inp.data('orig'))) postUpdate($inp);
  });

  /* ══════════════════════════════════════════
     MODALE RECTIFICATION
  ══════════════════════════════════════════ */
  var cPid=null, cStock=0;

  function fmtDate(d){
    if(!d)return''; var p=d.split('-'); return p[2]+'/'+p[1]+'/'+p[0];
  }

  function getReason(){
    return $('#r-reason-sel').val()==='autre'?$.trim($('#r-other').val()):$('#r-reason-sel').val();
  }

  function updatePreview(){
    var raw=$.trim($('#r-new-stock').val());
    var ns=parseFloat(raw.replace(',','.'));
    var reason=getReason(), date=$('#r-date').val();
    var ok=(raw!==''&&!isNaN(ns)&&ns>=0&&reason!==''&&date!=='');
    $('#r-submit').prop('disabled',!ok);
    if(!ok){$('#r-preview').removeClass('show');return;}
    var diff=ns-cStock;
    var label,color;
    if(diff>0){label='ENTRÉE +'+diff+' unité(s)';color='#2e7d32';}
    else if(diff<0){label='SORTIE '+diff+' unité(s)';color='#c62828';}
    else{label='Aucun changement nécessaire';color='#888';}
    $('#p-avant').text(cStock<=0?'Épuisé (0)':cStock);
    $('#p-apres').text(ns<=0?'Épuisé (0)':ns);
    $('#p-mv').css('color',color).text(label+' — daté au '+fmtDate(date));
    $('#r-preview').addClass('show');
  }

  /* Ouvrir */
  $(document).on('click','.btn-rectif',function(){
    var $btn=$(this);
    cPid=$btn.data('pid');
    cStock=parseFloat($btn.data('current'))||0;
    $('#r-name').text($btn.data('name'));
    $('#r-stock-actuel').text(cStock<=0?'Épuisé (0)':cStock);
    /* Pré-remplir date : fin de période si active, sinon aujourd'hui */
    var defDate=window.DATE_TO||(new Date().toISOString().substr(0,10));
    $('#r-date').val(defDate);
    /* Info période */
    if(window.HAS_PERIOD){
      var lbl='';
      if(window.DATE_FROM)lbl+='Du '+fmtDate(window.DATE_FROM)+' ';
      if(window.DATE_TO)lbl+='au '+fmtDate(window.DATE_TO);
      $('#r-period-label').text(lbl);
      $('#r-period-info').show();
    }else{$('#r-period-info').hide();}
    /* Reset */
    $('#r-new-stock').val('');$('#r-reason-sel').val('');
    $('#r-other').val('');$('#r-other-row').hide();
    $('#r-preview').removeClass('show');$('#r-submit').prop('disabled',true);
    $('#rectif-overlay').addClass('open');
    setTimeout(function(){$('#r-new-stock').focus();},100);
  });

  /* Fermer */
  function closeModal(){$('#rectif-overlay').removeClass('open');}
  $('#r-close,#r-cancel').on('click',closeModal);
  $('#rectif-overlay').on('click',function(e){if($(e.target).is('#rectif-overlay'))closeModal();});

  /* Motif autre */
  $('#r-reason-sel').on('change',function(){
    $('#r-other-row').toggle($(this).val()==='autre');
    updatePreview();
  });

  /* Preview live */
  $('#r-new-stock,#r-other,#r-date').on('input change',updatePreview);

  /* Soumettre */
  $('#r-submit').on('click',function(){
    var ns=parseFloat($('#r-new-stock').val().replace(',','.'));
    var reason=getReason(), date=$('#r-date').val();
    if(isNaN(ns)||ns<0||!reason||!date){alert('Veuillez remplir tous les champs.');return;}
    var diff=ns-cStock;
    if(diff===0){alert('Aucun écart — stock déjà à '+cStock+'. Aucun mouvement créé.');closeModal();return;}
    $(this).prop('disabled',true).text('Enregistrement…');
    $.ajax({
      url:'rectify-stock.php',type:'POST',dataType:'json',
      data:{csrf:window.CSRF_TOKEN,pid:cPid,new_stock:ns,reason:reason,date:date,
            date_from:window.DATE_FROM,date_to:window.DATE_TO}
    }).done(function(resp){
      if(!resp||!resp.ok){alert('Erreur: '+(resp&&resp.msg?resp.msg:'Inconnue'));return;}
      if(resp.nochange){closeModal();alert(resp.msg);return;}
      /* Mettre à jour la ligne */
      var $row=$('tr[data-pid="'+cPid+'"]');
      $row.find('.remaining-cell')
        .removeClass('text-danger text-warning')
        .addClass(ns<=0?'text-danger':ns<=5?'text-warning':'')
        .text(ns<=0?'Épuisé':ns);
      $row.find('.btn-rectif').data('current',ns);
      $row.data('current',ns);
      closeModal();
      alert('Rectification enregistrée !\n\nMouvement : '+(diff>0?'+':'')+diff+' unité(s)\nDate : '+fmtDate(date)+'\nMotif : '+reason);
    }).fail(function(xhr){alert('Erreur serveur ('+xhr.status+') : '+(xhr.responseText||'').substring(0,200));})
    .always(function(){$('#r-submit').prop('disabled',false).html('<i class="icon-ok"></i> Valider');});
  });

})(jQuery);
</script>
</body>
</html>