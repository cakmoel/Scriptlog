<?php if (!defined('SCRIPTLOG')) {
    exit();
} ?>
 <!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
<!-- Content Header (Page header) -->
    <section class="content-header">
      <h1><?=(isset($pageTitle) ? safe_html($pageTitle) : "") ; ?>
        <small>Control Panel</small>
      </h1>
      <ol class="breadcrumb">
        <li><a href="index.php?load=dashboard"><i class="fa fa-dashboard" aria-hidden="true"></i> Home </a></li>
        <li class="active"><a href="index.php?load=option-general"><?=(isset($pageTitle)) ? safe_html($pageTitle) : ""; ?> </a></li>
      </ol>
    </section>

<!-- Main content -->
<section class="content">
<div class="row">
<div class="col-md-8">
<div class="box box-primary">
<div class="box-header with-border"></div>
      <!-- /.box-header -->
<?php
if (isset($errors)) :
    ?>
<div class="alert alert-danger alert-dismissible">
<button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
<h2><i class="icon fa fa-warning" aria-hidden="true"></i> Invalid Form Data!</h2>
    <?php
    foreach ($errors as $e) :
        echo '<p>' . safe_html($e) . '</p>';
    endforeach;
    ?>
</div>

    <?php
endif;

if (isset($status)) :
    ?>  

<div class="alert alert-success alert-dismissible">
  <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
  <h2><i class="icon fa fa-check" aria-hidden="true"></i> Success!</h2>
    
    <?php
    foreach ($status as $s) :
        echo safe_html($s);
    endforeach;
    ?>
    
</div>

    <?php
endif;

$action = (isset($formAction)) ? $formAction : null;

?>

<div class="box-body">
  <form method="post" action="<?= generate_request('index.php', 'get', ['option-general', $action, 0])['link']; ?>" >
    <table class="table table-bordered table-striped" aria-describedby="general-setting">
          <tbody>
          <?php
            if (is_array($settings)) :
                $i = 0;
                $settings = \Scriptlog\Core\SettingMeta::sortByTask($settings);
                foreach ($settings as $s) :
                    $meta = \Scriptlog\Core\SettingMeta::meta($s['setting_name']);
                    if ($meta === null) {
                        continue;
                    }
                    $setting_name = $meta['label'];
                    $setting_description = $meta['description'];
?>
            <tr>
              <th>
              <label for="<?=(isset($s['setting_name'])) ? safe_html($s['setting_name']) : ""; ?>"><?= safe_html($setting_name); ?></label>
              <br><small><?= safe_html($setting_description); ?></small>
              </th>
              <td>
                <input type="hidden" name="<?= 'setting_id[' . $s['ID'] . ']'; ?>" value="<?= safe_html((int)$s['ID']);?>">
                <input type="text" name="<?= 'setting_value[' . $s['ID'] . ']' ?>" class="form-control" id="<?=(isset($s['setting_name'])) ? safe_html($s['setting_name']) : ""; ?>" value="<?= safe_html($s['setting_value']); ?>" maxlength="255" <?= (!empty($meta['secret']) || !empty($meta['readOnly'])) ? 'readonly' : ''; ?> >
              </td>
            </tr>
             
                    <?php
                          $i++;
                endforeach;
            endif;
            ?>
          </tbody>
        </table>
        <div class="box-footer">
        <input type="hidden" name="csrfToken" value="<?=(isset($csrfToken)) ? $csrfToken : ""; ?>">  
        <input type="submit" name="configFormSubmit" class="btn btn-primary" value="<?=(empty($s)) ?: "Update" ?>">
        <input type="submit" name="clearCacheSubmit" class="btn btn-warning" value="Clear Page Cache">
        </div>
     </form>
</div>
  </div>
   <!-- /.box-primary -->
   <div class="box box-primary">
    <div class="box-header with-border">
      <h3 class="box-title">Page Cache</h3>
    </div>
    <div class="box-body">
      <form method="post" action="index.php?load=option-general">
        <div class="checkbox">
          <label>
            <input type="checkbox" name="cache_enabled" value="1" <?= (!empty($cacheEnabled)) ? 'checked' : ''; ?>>
            Enable full-page caching for anonymous visitors
          </label>
        </div>
        <div class="form-group">
          <label for="cache_lifetime">Cache lifetime (seconds)</label>
          <input type="number" name="cache_lifetime" id="cache_lifetime" class="form-control" value="<?= (isset($cacheLifetime)) ? safe_html($cacheLifetime) : 3600; ?>" min="60" max="86400">
          <p class="help-block">How long a cached page stays valid before regeneration (default 3600).</p>
        </div>
        <div class="box-footer">
          <input type="hidden" name="csrfToken" value="<?= (isset($csrfToken)) ? $csrfToken : ""; ?>">
          <input type="submit" name="cacheConfigSubmit" class="btn btn-primary" value="Save Cache Settings">
        </div>
      </form>
    </div>
  </div>
 </div>
    <!--- /.col-md-6 -->
</div>
</section>
    <!-- /.content -->
</div>
<!-- /.content-wrapper -->
