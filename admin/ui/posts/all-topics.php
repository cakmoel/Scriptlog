<?php if (!defined('SCRIPTLOG')) {
    exit();
} ?>
 <!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
<!-- Content Header (Page header) -->
    <section class="content-header">
      <h1>
        <?=(isset($pageTitle)) ? $pageTitle : ""; ?>
        <small><a href="index.php?load=topics&action=newTopic&Id=0"
                    class="btn btn-primary"> <i class="fa fa-plus-circle" aria-hidden="true"></i> Add New
                </a></small>
      </h1>
      <ol class="breadcrumb">
        <li><a href="index.php?load=dashboard"><i class="fa fa-dashboard" aria-hidden="true"></i> Home </a></li>
        <li><a href="index.php?load=topics">Topics </a></li>
        <li class="active">Data Topics</li>
      </ol>
    </section>

    <!-- Main content -->
    <section class="content">
      <div class="row">
         <div class="col-xs-12">
         <?php
            if (isset($errors)) :
                ?>
         <div class="alert alert-danger alert-dismissible">
                <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                <h4><i class="icon fa fa-ban"></i> Alert!</h4>
                <?php
                foreach ($errors as $e) :
                    echo safe_html($e);
                endforeach;
                ?>
          </div>
                <?php
            endif;
            ?>
         
         <?php
            if (isset($status)) :
                ?>
         <div class="alert alert-success alert-dismissible">
                <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                <h2><i class="icon fa fa-check"></i> Success!</h2>
                       <?php
                        foreach ($status as $s) :
                            echo safe_html($s);
                        endforeach;
                        ?>
          </div>
                <?php
            endif;
            ?>
         
            <div class="box box-primary">
               <div class="box-header with-border">
                 <h2 class="box-title">
                   <?=(isset($topicsTotal)) ? $topicsTotal : 0; ?>
                   <?=($topicsTotal != 1) ? 'Categories' : 'Category'; ?>
                   in Total  
                 </h2>
               </div>
              <!-- /.box-header -->
              
              <div class="box-body table-responsive">
                  <table id="scriptlog-table" class="table table-bordered table-striped" aria-describedby="all topics">
                <thead>
                <tr>
                  <th>#</th>
                  <th>Name</th>
                  <th>Link</th>
                  <th>Status</th>
                  <th>Edit</th>
                  <th>Delete</th>
                </tr>
                </thead>
                <tbody>
                  <?php
                    if (is_array($categories)) :
                        $no = 0;
                        foreach ($categories as $topic) :
                            $no++;
                            ?>
                     <tr>
                      <td><?= $no; ?></td>
                      <td><?= safe_html($topic['topic_title']); ?></td>
                      <td><?= safe_html($topic['topic_slug']); ?></td>
                      <td><?= safe_html($topic['topic_status']); ?></td>

                      <td>
                       <a href="<?=generate_request("index.php", 'get', ['topics', 'editTopic', $topic['ID']])['link']; ?>" class="btn btn-warning" title="Edit topic">
                       <i class="fa fa-pencil fa-fw" aria-hidden="true"></i> </a>
                       </td>
                       <td>
                       <a href="javascript:deleteTopic('<?= abs((int)$topic['ID']); ?>', '<?= safe_html($topic['topic_title']); ?>')" class="btn btn-danger" title="Delete topic">
                       <i class="fa fa-trash-o fa-fw" aria-hidden="true"></i> </a>
                       </td>

                     </tr>
                            <?php
                        endforeach;
                    endif;
                    ?>

                </tbody>
                <tfoot>
                <tr>
                  <th>#</th>
                  <th>Name</th>
                  <th>Link</th>
                  <th>Status</th>
                  <th>Edit</th>
                  <th>Delete</th>
                </tr>
                </tfoot>
              </table>
              </div>
                  <!-- /.box-body -->
            </div>
               <!-- /.box -->
         </div>
            <!-- /.col-xs-12 -->
      </div>
           <!-- /.row -->
    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
<script type="text/javascript" nonce="<?= defined('CSP_NONCE') ? CSP_NONCE : ''; ?>">
function deleteTopic(id, title)
  {
      if (confirm("Are you sure want to delete Topic '" + title + "'"))
      {
        window.location.href = 'index.php?load=topics&action=deleteTopic&Id=' + id + '&csrfToken=<?= rawurlencode(admin_action_token()) ?>';
      }
  }
</script>