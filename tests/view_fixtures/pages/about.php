<?php $this->layout('main'); ?>
<?php $this->start('scripts'); ?><script>console.log('about');</script><?php $this->stop(); ?>
<h1><?php echo $this->title; ?></h1>
<p><?php echo $intro; ?></p>
<p>作者：<?php echo $this->author; ?></p>