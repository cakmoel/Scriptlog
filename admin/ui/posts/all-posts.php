<?php if (!defined('SCRIPTLOG')) {
    exit();
} ?>

<div class="content-wrapper">

  <section class="content-header">
    <h1>
      <?= (isset($pageTitle)) ? $pageTitle : ""; ?>
      <small>
        <a href="<?= generate_request('index.php', 'get', ['posts', ActionConst::NEWPOST, 0])['link']; ?>" class="btn btn-primary"> <i class="fa fa-plus-circle" aria-hidden="true"></i> Add New</a>
      </small>
    </h1>
    <ol class="breadcrumb">
      <li><a href="index.php?load=dashboard"><i class="fa fa-dashboard" aria-hidden="true"></i> Home </a></li>
      <li><a href="index.php?load=posts">Posts </a></li>
      <li class="active">Data Posts</li>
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
            <h4><i class="icon fa fa-ban" aria-hidden="true"></i> Error!</h4>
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
        if (isset($status)) {
            ?>
        
          <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
            <h4><i class="icon fa fa-check" aria-hidden="true"></i> Success!</h4>
            <?php
            foreach ($status as $s) :
                echo safe_html($s);
            endforeach;
            ?>
          </div>

            <?php
        }
        ?>

        <div class="box box-primary">
          <div class="box-header with-border">
            <h2 class="box-title"> <?= (isset($postsTotal)) ? $postsTotal : 0; ?>
              Post<?= ($postsTotal !== 1) ? 's' : ''; ?>
              in Total
            </h2>
          </div>
          <!-- /.box-header -->

          <div class="box-body table-responsive">
            <table id="scriptlog-table" class="table table-bordered table-striped" aria-describedby="all posts">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Title</th>
                  <th>Author</th>
                  <th>Date</th>
                  <th>Status</th>
                  <th>Edit</th>
                  <th>Delete</th>
                </tr>
              </thead>
              <tbody>
                <?php
                if (is_array($posts)) :
                    $no = 0;
                    foreach ($posts as $p => $post) :
                        $no++;
                        ?>

                    <tr>
                      <td><?= $no; ?></td>
                      <td><?= safe_html($post['post_title']); ?></td>
                      <td><?= safe_html($post['user_login']); ?></td>
                      <td><?= isset($post['post_modified']) ? safe_html(make_date($post['post_modified'])) : safe_html(make_date($post['post_date'])); ?></td>

                      <td>
                        <?php
                        $statusLabel = post_status_label($post['post_status']);
                        $statusClass = 'label-default';
                        if ($post['post_status'] === 'publish') {
                            $statusClass = 'label-success';
                        } elseif ($post['post_status'] === 'scheduled') {
                            $statusClass = 'label-primary';
                        }
                        ?>
                        <span class="label <?= $statusClass; ?>"><?= safe_html($statusLabel); ?></span>
                      </td>

                      <td>
                        <a href="<?= generate_request("index.php", 'get', ['posts', ActionConst::EDITPOST, $post['ID']])['link']; ?>" class="btn btn-warning" title="Edit post">
                          <i class="fa fa-pencil fa-fw" aria-hidden="true"></i> </a>
                      </td>
                      <td>
                        <a href="javascript:deletePost('<?= abs((int)$post['ID']); ?>', '<?= safe_html($post['post_title']); ?>')" class="btn btn-danger" title="Delete post">
                          <i class="fa fa-trash-o fa-fw"></i> </a>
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
                  <th>Title</th>
                  <th>Author</th>
                  <th>Date</th>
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
function deletePost(id, title) {
    if (confirm("Are you sure want to delete Post '" + title + "'")) {
      window.location.href = 'index.php?load=posts&action=deletePost&Id=' + id + '&csrfToken=<?= rawurlencode(admin_action_token()) ?>';
    }
  }
</script>