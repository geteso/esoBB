<?php
/**
 * This file is part of the esoBB project, a derivative of esoTalk.
 * It has been modified by several contributors.  (contact@geteso.org)
 * Copyright (C) 2023 esoTalk, esoBB.  <https://geteso.org>
 * 
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * 
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * 
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * Conversation view: displays conversation header, pagination, posts,
 * and reply box.
 */
if(!defined("IN_ESO"))exit;?>
<?php
// If we're trying to start a new conversation but we can't, display an error message.
if(!$this->conversation["id"] and ($error=$this->canStartConversation())!==true):echo $this->eso->htmlMessage($error);
else:

// If we're starting a new conversation, we'll need a big form around the whole page.
if(!$this->conversation["id"]):?><form id='sconvo' action='<?php echo curLink();?>' method='post' enctype='multipart/form-data'><?php endif; ?>

<div id='cHdr'>

<div id='cInfo'>
<?php if($this->conversation["id"]):?><form action='<?php echo curLink();?>' method='post'><?php endif;?>

<?php // Title (and star) ?>
<h2>
<?php echo $this->eso->htmlStar($this->conversation["id"],$this->conversation["starred"]);?> 
<?php if($this->canEditTitle()):?>
<input id='cTitle' name='cTitle' type='text' class='text<?php if($this->conversation["id"]):?> editable<?php endif;?>' value='<?php echo $this->conversation["title"];?>' tabindex='10' maxlength='40'/>
<?php else:?><span id='cTitle'><?php echo @$this->conversation["title"];?></span><?php endif;?>
</h2>

<?php // Tags ?>
<dl>
<dt><?php echo $language["Tags"];?></dt>
<dd><?php if($this->canEditTags()):?>
<input id='cTags' name='cTags' type='text' class='text<?php if($this->conversation["id"]):?> editable<?php endif;?>' value='<?php echo $this->conversation["tags"];?>' tabindex='20' maxlength='255'/>
<?php if($this->conversation["id"]):?>
<input type='hidden' name='token' value='<?php echo $_SESSION["token"];?>'/>
<?php echo $this->eso->skin->button(array("value"=>$language["Save changes"],"id"=>"saveTitleTags","name"=>"saveTitleTags"));?>
<?php endif;?>
<?php else:?><span id='cTags'><?php echo $this->linkTags(@$this->conversation["tags"]);?>&nbsp;</span><?php endif;?>
<?php if(!$this->conversation["id"] and (empty($_POST["cTitle"]) or empty($_POST["cTags"]))):?>
<script type='text/javascript'>
// <![CDATA[
<?php if(empty($_POST["cTitle"])):?>makePlaceholder(document.getElementById("cTitle"), document.getElementById("cTitle").value);<?php endif;?>
<?php if(empty($_POST["cTags"])):?>makePlaceholder(document.getElementById("cTags"), document.getElementById("cTags").value);<?php endif;?>
// ]]>
</script>
<?php endif;?>
</dd>

<?php // Labels ?>
<dt><?php echo $language["Labels"];?></dt>
<dd id='cLabels'><?php
foreach($this->eso->labels as $k=>$v)echo "<span class='label $k'".(!in_array($k,$this->conversation["labels"])?" style='display:none'":"").">{$language["labels"][$k]}</span> ";?></dd>
</dl>

<?php if($this->conversation["id"]):?></form><?php endif;?>
</div>

<?php // Members allowed list ?>
<dl id='allowed'>
<dt><?php echo $language["Members allowed to view this conversation"];?></dt>
<dd>
<span id='allowedList'><?php echo $this->htmlMembersAllowedList($this->conversation["membersAllowed"]);?></span>
<?php if($this->canEditMembersAllowed()):?>
<?php if($this->conversation["id"]):?><form action='<?php echo curLink();?>' method='post'><div>
<input type='hidden' name='token' value='<?php echo $_SESSION["token"];?>'/><?php endif;?>
<input id='addMember' name='member' type='text' class='text' tabindex='60' maxlength='31'/>
<?php echo $this->eso->skin->button(array("id"=>"addMemberSubmit","name"=>"addMember","value"=>$language["Add member"]));?>
<?php if($this->conversation["id"]):?></div></form><?php endif;?>
<?php endif;?>
</dd>
</dl>

</div>

<?php $this->callHook("afterRenderHeader");?>

<?php
// The member's "Display the scrollbar" setting. With a side rail ("left" or "right"), the posts load as the user scrolls,
// and the bars are only there for browsers without JavaScript.
$nav=$this->conversation["id"]?$this->eso->pageScroll():"bar";
$rail=($nav=="left" or $nav=="right");
?>
<div id='cContent'<?php if($rail)echo " class='rail".ucfirst($nav)."'";?>>
<?php
if($rail):?>
<script type='text/javascript'>document.getElementById("cContent").className+=" withRail<?php if($this->startFrom+$config["postsPerPage"]<$this->conversation["postCount"])echo " moreBelow";?>";if(document.getElementById("body"))document.getElementById("body").className+=" withRail";</script>
<?php endif;?>

<?php
// The side rail: the same parts as the bar (Previous, First, a track with the handle and the unread area, Last, Next),
if($rail):
	$postCount=$this->conversation["postCount"];
	$at=function($n)use($postCount){return $postCount>1?round(min(1,max(0,$n/($postCount-1))),4):0;};
	$railLastRead=$this->eso->user?min($postCount,(int)$this->conversation["lastRead"]):$postCount;
	$railPrevious=$this->startFrom<=0
		?"<a class='previous disabled' title='{$language["Previous"]}'>{$language["Previous"]}</a>"
		:"<a href='".makeLink($this->conversation["id"],$this->conversation["slug"],"?start=".max(0,$this->startFrom-$config["postsPerPage"]))."' class='previous' title='{$language["Previous"]}'>{$language["Previous"]}</a>";
	$railNext=$this->startFrom+$config["postsPerPage"]>=$postCount
		?"<a class='next disabled' title='{$language["Next"]}'>{$language["Next"]}</a>"
		:"<a href='".makeLink($this->conversation["id"],$this->conversation["slug"],"?start=".min($postCount,$this->startFrom+$config["postsPerPage"]))."' class='next' title='{$language["Next"]}'>{$language["Next"]}</a>";
?>
<div id='cRail'>
<ul class='pg rail'>
<li class='top'><?php echo $railPrevious;?><a href='<?php echo makeLink($this->conversation["id"],$this->conversation["slug"]);?>' class='first' title='<?php echo $language["First"];?>'><?php echo $language["First"];?></a></li>
<li class='middle'>
<a href='<?php echo makeLink($this->conversation["id"],$this->conversation["slug"],"?start=unread");?>' class='unread' style='top:calc((100% - 90px) * <?php echo $at($railLastRead);?> + 45px)<?php if($railLastRead>=$postCount)echo "; display:none";?>'><?php echo $language["unread"];?></a>
<div class='viewing' style='top:calc((100% - 90px) * <?php echo $at($this->startFrom);?>)'><div><?php printf($language["viewingPost"],"<span class='pgFrom'>".($this->startFrom+1)."</span>","<span class='pgCount'>$postCount</span>");?></div></div>
</li>
<li class='bottom'><a href='<?php echo makeLink($this->conversation["id"],$this->conversation["slug"],"?start=last");?>' class='last' title='<?php echo $language["Last"];?>'><?php echo $language["Last"];?></a><?php echo $railNext;?></li>
</ul>
</div>
<div id='cMain'>
<?php endif;?>

<div id='cBody'<?php if(empty($this->conversation["posts"]))echo " style='display:none'";?>>

<?php
// Generate the pagination bar!
// Work out pagination percentages.
if($this->conversation["postCount"]>0){

	// $handleWidth is a rough width, in %, of the pagination bar handle, used to work out the percent per post.
	$handleWidth=max($config["postsPerPage"]/$this->conversation["postCount"],0.2)*100;

	// $percentPerPost is the width, in %, of the pagination bar distributed to a single post. 
	if($this->conversation["postCount"]<=$config["postsPerPage"])$percentPerPost=100/$this->conversation["postCount"];
	else $percentPerPost=$this->conversation["postCount"]?(100-$handleWidth)/($this->conversation["postCount"]-$config["postsPerPage"]):0;

	// $showingPercent is the number of posts displaying multiplied by the % per post.
	$showingPercent=max($percentPerPost*min($this->conversation["postCount"]-$this->startFrom,$config["postsPerPage"]),20);
	
	// $leftPercent is the offset of the pagination bar handle from the left.
	$leftPercent=max(0,min(100-$showingPercent,$this->startFrom*$percentPerPost));
	$rightPercent=100-($showingPercent+$leftPercent);

	// $unreadLeft is the offset of the unread section of the pagination bar from the left.
	$unreadLeft=($this->eso->user and $this->conversation["id"])?min($this->conversation["postCount"],$this->conversation["lastRead"])*(100/$this->conversation["postCount"]):100;
	$unreadWidth=max(0,100-$unreadLeft);

// Everything defaults to 0.
}else $percentPerPost=$unreadLeft=$showingPercent=$leftPercent=$rightPercent=$unreadWidth=0;

// Generate the buttons.
$previousButton=$this->startFrom<=0
	?"<a class='previous disabled' title='{$language["Previous"]}'>{$language["Previous"]}</a>"
	:"<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?start=".max(0,$this->startFrom-$config["postsPerPage"]))."' class='previous' title='{$language["Previous"]}'>{$language["Previous"]}</a>";
$firstButton="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"])."' class='first' title='{$language["First"]}'>{$language["First"]}</a>";
$lastButton="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?start=last")."' class='last' title='{$language["Last"]}'>{$language["Last"]}</a>";
$nextButton=$this->startFrom+min($config["postsPerPage"],$this->conversation["postCount"]-$this->startFrom)>=$this->conversation["postCount"]
	?"<a class='next disabled' title='{$language["Next"]}'>{$language["Next"]}</a>"
	:"<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?start=".min($this->conversation["postCount"],$this->startFrom+$config["postsPerPage"]))."' class='next' title='{$language["Next"]}'>{$language["Next"]}</a>";

// Generate the viewing text: "11-30 of 41 posts".
$viewing=sprintf($language["viewingPosts"],"<span class='pgFrom'>".($this->startFrom+1)."</span>","<span class='pgTo'>".($this->startFrom+min($config["postsPerPage"],$this->conversation["postCount"]-$this->startFrom))."</span>","<span class='pgCount'>{$this->conversation["postCount"]}</span>");

// Put everything together.
$paginationHtml="<ul id='pagination' class='pg'>
<li class='left'>$previousButton $firstButton</li>
<li class='middle'>
<div style='width:$showingPercent%; margin-left:$leftPercent%; margin-right:$rightPercent%;' class='viewing' title='".strip_tags($viewing)."'><div>$viewing</div></div>
<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?start=unread")."' style='width:$unreadWidth%; margin-left:$unreadLeft%;' class='unread'>{$language["unread"]}</a>
</li>
<li class='right'>$lastButton $nextButton</li>
</ul>";

if($nav=="pages"){
	$perPage=$config["postsPerPage"];
	$pageCount=max(1,ceil($this->conversation["postCount"]/$perPage));
	$currentPage=floor($this->startFrom/$perPage)+1;
	$readTo=($this->eso->user and $this->conversation["id"])?min($this->conversation["postCount"],$this->conversation["lastRead"]):$this->conversation["postCount"];
	$firstUnreadPage=$readTo<$this->conversation["postCount"]?floor($readTo/$perPage)+1:$pageCount+1;
	$from=max(1,min($currentPage-3,$pageCount-6));
	$to=min($pageCount,$from+6);
	$pageButtons=$from>1?"<span class='more'>&hellip;</span>":"";
	for($p=$from;$p<=$to;$p++){
		$class="page".($p>=$firstUnreadPage?" unreadPage":"");
		$title=sprintf(strip_tags($language["viewingPosts"]),($p-1)*$perPage+1,min($p*$perPage,$this->conversation["postCount"]),$this->conversation["postCount"]);
		$pageButtons.=$p==$currentPage
			?"<span class='$class current' title='$title'>$p</span>"
			:"<a href='".makeLink($this->conversation["id"],$this->conversation["slug"],$p>1?"?start=".(($p-1)*$perPage):"")."' class='$class' title='$title'>$p</a>";
	}
	if($to<$pageCount)$pageButtons.="<span class='more'>&hellip;</span>";
	$paginationHtml="<ul id='pagination' class='pg pages'>
<li class='left'>$previousButton $firstButton</li>
<li class='middle'>$pageButtons</li>
<li class='right'>$lastButton $nextButton</li>
</ul>";
}

// Output the first pagination bar. (With the side rail, only for browsers without JavaScript.)
$this->callHook("beforeRenderPagination",array(&$paginationHtml));
echo $rail?"<noscript>$paginationHtml</noscript>":$paginationHtml;
?>

<div id='cPosts'>

<script type='text/javascript'>
// <![CDATA[
<?php
// Make lots of link templates that can be used by JavaScript (functions below), and when rendering the posts in PHP (further below).
$memberLink="<a href='".makeLink("profile","%d")."'>%s</a>";
$editedBy="({$language["edited by"]} %s %s)";
$deletedBy="({$language["deleted by"]})";
$quoteLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?quotePost=%s",$this->startFrom?"&start=$this->startFrom":"","#reply")."' onclick='Conversation.quotePost(%s);return false'>{$language["quote"]}</a>";
$editLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?editPost=%s",$this->startFrom?"&start=$this->startFrom":"","#p%s")."' onclick='Conversation.editPost(%s);return false'>{$language["edit"]}</a>";
$deleteLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?deletePost=%s",$this->startFrom?"&start=$this->startFrom":"","&token=%t")."' onclick='Conversation.deletePost(%s);return false'>{$language["delete"]}</a>";
$restoreLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?restorePost=%s",$this->startFrom?"&start=$this->startFrom":"","&token=%t")."' onclick='Conversation.restorePost(%s);return false'>{$language["restore"]}</a>";
$showDeletedLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?showDeletedPost=%s",$this->startFrom?"&start=$this->startFrom":"")."' onclick='Conversation.showDeletedPost(%s);return false'>{$language["show"]}</a>";
$hideDeletedLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?start=$this->startFrom")."' onclick='Conversation.hideDeletedPost(%s);return false'>{$language["hide"]}</a>";$lastAction="(<abbr title='%s'>{$language["online"]}</abbr>)";$permalink=makeLink("post","%s");
$deleteForeverLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?deletePostForever=%s",$this->startFrom?"&start=$this->startFrom":"","&token=%t")."' onclick='Conversation.deletePostForever(%s);return false'>{$language["delete forever"]}</a>";
$hiddenBy="(%s)";
$hideLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?hidePost=%s",$this->startFrom?"&start=$this->startFrom":"","&token=%t")."' class='hideLink' title='{$language["hide"]}' onclick='Conversation.hidePost(%s);return false'></a>";
$unhideLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?unhidePost=%s",$this->startFrom?"&start=$this->startFrom":"","&token=%t")."' class='showLink' title='{$language["show"]}' onclick='Conversation.unhidePost(%s);return false'></a>";
$showHiddenLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?showHiddenPost=%s",$this->startFrom?"&start=$this->startFrom":"")."' class='showLink' title='{$language["show"]}' onclick='Conversation.showHiddenPost(%s);return false'></a>";
$hideHiddenLink="<a href='".makeLink($this->conversation["id"], $this->conversation["slug"],"?start=$this->startFrom")."' class='hideLink' title='{$language["hide"]}' onclick='Conversation.hideHiddenPost(%s);return false'></a>";?>
function makeMemberLink(memberId, member) {return "<?php echo $memberLink;?>".replace("%d", memberId).replace("%s", member);}
function makeEditedBy(member, time) {return "<?php echo $editedBy;?>".replace("%s", member).replace("%s", time);}
function makeDeletedBy(member) {return "<?php echo $deletedBy;?>".replace("%s", member);}
function makeHiddenBy(reason) {return "<?php echo $hiddenBy;?>".replace("%s", reason);}
function makeHideLink(postId) {return "<?php echo $hideLink;?>".replace(/%s/g, postId).replace("%t", eso.token);}
function makeUnhideLink(postId) {return "<?php echo $unhideLink;?>".replace(/%s/g, postId).replace("%t", eso.token);}
function makeShowHiddenLink(postId) {return "<?php echo $showHiddenLink;?>".replace(/%s/g, postId);}
function makeHideHiddenLink(postId) {return "<?php echo $hideHiddenLink;?>".replace(/%s/g, postId);}
function makeQuoteLink(postId) {return "<?php echo $quoteLink;?>".replace(/%s/g, postId);}
function makeEditLink(postId) {return "<?php echo $editLink;?>".replace(/%s/g, postId).replace("%t", eso.token);}
function makeDeleteLink(postId) {return "<?php echo $deleteLink;?>".replace(/%s/g, postId).replace("%t", eso.token);}
function makeRestoreLink(postId) {return "<?php echo $restoreLink;?>".replace(/%s/g, postId);}
function makeShowDeletedLink(postId) {return "<?php echo $showDeletedLink;?>".replace(/%s/g, postId);}
function makeHideDeletedLink(postId) {return "<?php echo $hideDeletedLink;?>".replace(/%s/g, postId);}
function makeDeleteForeverLink(postId) {return "<?php echo $deleteForeverLink;?>".replace(/%s/g, postId);}
function makeLastAction(lastAction) {return "<?php echo $lastAction;?>".replace("%s", lastAction);}
function makePermalink(postId) {return "<?php echo $permalink;?>".replace("%s", postId);}
// ]]>
</script>

<?php
// Loop through the posts and output them.
if(!empty($this->conversation["posts"])):
$side=false;
$alternateAvatars=false;
switch(!empty($this->eso->user["avatarAlignment"])?$this->eso->user["avatarAlignment"]:$_SESSION["avatarAlignment"]){
	case "right":$side="r";break;
	case "left":$side="l";break;
	case "none":break;
	default:$side=$this->startFrom%2?"l":"r";$alternateAvatars=true;
}
// Deleted and hidden posts are shown collapsed, outside of any post 'group'.
$collapsed=function($post){return !empty($post["deleteMember"]) or !empty($post["hidden"]);};
// Work out which side each post's avatar goes on as if hidden posts were shown.
$sides=array();
foreach($this->conversation["posts"] as $k=>$post){
	if(!empty($post["deleteMember"]))continue;
	$sides[$k]=$side;
	if($alternateAvatars and isset($this->conversation["posts"][$k+1]["memberId"]) and empty($this->conversation["posts"][$k+1]["deleteMember"]) and $this->conversation["posts"][$k+1]["memberId"]!=$post["memberId"])$side=$side=="r"?"l":"r";
}
foreach($this->conversation["posts"] as $k=>$post):
$singlePost=false;
if(isset($sides[$k]))$side=$sides[$k];

// If this post is deleted...
if(!empty($post["deleteMember"])):?>
<hr/><div class='p deleted' id='p<?php echo $post["id"];?>'><div class='hdr'>
<div class='pInfo'>
<h3><?php echo $post["name"];?></h3>
<span title='<?php echo $post["date"];?>' class='pTime'><a href='<?php echo str_replace("%s",$post["id"],$permalink);?>'><?php echo relativeTime($post["time"]);?></a></span>
<span><?php printf($deletedBy,$post["deleteMember"]);?></span>
</div>
<div class='controls'><?php if($post["canEdit"]):?><span><?php echo str_replace("%s",$post["id"],$this->showingDeletedPost==$post["id"]?$hideDeletedLink:$showDeletedLink);?></span> <span><?php echo str_replace(array("%s","%t"),array($post["id"],$_SESSION["token"]),$restoreLink);?></span> <?php endif;?>
<?php if($post["canDelete"]):?><span><?php echo str_replace(array("%s","%t"),array($post["id"],$_SESSION["token"]),$deleteForeverLink);?></span><?php endif;?></div>
</div>
<?php if($this->showingDeletedPost==$post["id"]):?><div class='body'><?php echo $post["body"];?></div><?php endif;?>
</div>
<?php continue;endif;

// If this post is hidden from the user.
if(!empty($post["hidden"])):
$joinAbove=(isset($this->conversation["posts"][$k-1]["memberId"]) and $this->conversation["posts"][$k-1]["memberId"]==$post["memberId"] and !$collapsed($this->conversation["posts"][$k-1]));
$joinBelow=(isset($this->conversation["posts"][$k+1]["memberId"]) and $this->conversation["posts"][$k+1]["memberId"]==$post["memberId"] and empty($this->conversation["posts"][$k+1]["deleteMember"]));
$toggle="<div class='showHide ".($side!="l"?"onLeft":"onRight")."'>".str_replace(array("%s","%t"),array($post["id"],$_SESSION["token"]),!empty($post["hiddenByUser"])?$unhideLink:(!empty($post["body"])?$hideHiddenLink:$showHiddenLink))."</div>";?>
<hr/><div class='p hiddenPost<?php if($joinAbove)echo " joinAbove";if($joinBelow)echo " joinBelow";?>' id='p<?php echo $post["id"];?>'><div class='hdr'>
<?php echo $toggle;?><div class='pInfo'>
<h3><?php echo $post["name"];?></h3>
<span title='<?php echo $post["date"];?>' class='pTime'><a href='<?php echo str_replace("%s",$post["id"],$permalink);?>'><?php echo relativeTime($post["time"]);?></a></span>
<span><?php printf($hiddenBy,$post["hidden"]);?></span>
</div>
</div>
<?php if(!empty($post["body"])):?><div class='body'><?php echo $this->displayPost($post["body"]);?></div><?php endif;?>
</div>
<?php continue;endif;

// If the post before this one is by a different member to this one, start a new post 'group'.
if(!isset($this->conversation["posts"][$k-1]["memberId"]) or $this->conversation["posts"][$k-1]["memberId"]!=$post["memberId"] or $collapsed($this->conversation["posts"][$k-1])):?>
<hr/><div class='p <?php if($side)echo $side;?> c<?php echo $post["color"];?>'<?php
	if(!isset($this->conversation["posts"][$k+1]["memberId"]) or $this->conversation["posts"][$k+1]["memberId"]!=$post["memberId"] or $collapsed($this->conversation["posts"][$k+1])):$singlePost=true;?> id='p<?php echo $post["id"];?>'<?php
	endif;?>>
<div class='parts'>
<?php endif;

// Regardless of post 'groups', output this individual post. ?>
<div<?php if(!$singlePost):?> id='p<?php echo $post["id"];?>'<?php endif;?>>
<div class='hdr'>
<?php if($side): ?><div class='thumb'><?php echo str_replace(array("%d","%s"),array($post["memberId"],"<img src='" . ($post["thumb"] ? $post["thumb"] : "skins/{$config["skin"]}/" . (isset($this->eso->skin->avatarThumb) ? $this->eso->skin->avatarThumb : "avatarThumb.svg")) . "' alt=''/>"),$memberLink);?></div>
<?php endif;
// Hide goes in first bar opposite the avatar (on left if none) apart from controls.
if($this->eso->user):?><div class='showHide <?php echo $side!="l"?"onLeft":"onRight";?>'><?php echo str_replace(array("%s","%t"),array($post["id"],$_SESSION["token"]),$hideLink);?></div>
<?php endif;?>
<div class='pInfo'>
<h3><?php echo str_replace(array("%d","%s"),array($post["memberId"],$post["name"]),$memberLink);?></h3>
<span title='<?php echo $post["date"];?>' class='pTime'><a href='<?php echo str_replace("%s",$post["id"],$permalink);?>'><?php echo relativeTime($post["time"]);?></a></span>
<?php if($post["editTime"]):?><span id='editedBy'><?php printf($editedBy,$post["editMember"],relativeTime($post["editTime"]));?></span>
<?php endif;if(!empty($post["accounts"])):?><form action='<?php echo curLink();?>' method='post'><div style='display:inline'><select onchange='Conversation.changeMemberGroup(<?php echo $post["memberId"];?>,this.value)' name='group'>
	<?php foreach($post["accounts"] as $group):?><option value='<?php echo $group;?>'<?php if($group==$post["account"])echo " selected='selected'";?>><?php echo $language[$group];?></option><?php endforeach;?></select></div> <noscript><div style='display:inline'><input name='saveGroup' type='submit' value='Save' class='save'/><input type='hidden' name='member' value='<?php echo $post["memberId"];?>'/></div></noscript></form>
<?php elseif($post["account"]!="Member"):?><span><?php echo $language[$post["account"]];?></span>
<?php endif;if($post["lastAction"]):?><span><?php printf($lastAction,$post["lastAction"]);?></span>
<?php endif;foreach((array)$post["info"] as $info)echo "<span>$info</span>\n";?>
</div>
<div class='controls'><?php if($this->editingPost==$post["id"]):echo implode(" ",$this->getEditControls("p".$post["id"]));else:?><?php if($this->canReply()===true)echo str_replace("%s",$post["id"],$quoteLink)," ";?><?php if($post["canEdit"])echo str_replace("%s",$post["id"],$editLink)," ",str_replace(array("%s","%t"),array($post["id"],$_SESSION["token"]),$deleteLink)," ";?><?php foreach((array)$post["controls"] as $control)echo $control," ";?><?php endif;?></div>
</div>
<div class='body<?php if($this->editingPost==$post["id"]):?> edit<?php endif;?>'>
<?php echo $this->editingPost==$post["id"]?$this->getEditArea($post["id"],$this->formatForEditing($post["body"])):$this->displayPost($post["body"]);?>
<?php $this->callHook("postFooter", array($post)); ?>
</div>
</div>
<?php

// If the post after this one is by a different member to this one, end the post 'group'.
if(!isset($this->conversation["posts"][$k+1]["memberId"]) or $this->conversation["posts"][$k+1]["memberId"]!=$post["memberId"] or $collapsed($this->conversation["posts"][$k+1])):?>
</div>
<?php if($side):?><div class='avatar'><?php echo str_replace(array("%d","%s"),array($post["memberId"],"<img src='".($post["avatar"]?$post["avatar"]:("skins/{$config["skin"]}/" . ($side == "l" ? (isset($this->eso->skin->avatarLeft) ? $this->eso->skin->avatarLeft : "avatarLeft.svg") : (isset($this->eso->skin->avatarRight) ? $this->eso->skin->avatarRight : "avatarRight.svg"))))."' alt=''/>"),$memberLink);?></div><?php endif;?>
<div class='clear'></div>
</div>

<?php endif;
endforeach;
endif;
?>

</div>

<hr/>

<?php
// Output the second pagination bar.
$paginationBottom=str_replace("id='pagination'","id='paginationBottom'",$paginationHtml);
echo $rail?"<noscript>$paginationBottom</noscript>":$paginationBottom;
?>

</div>

<?php
// With the side rail, the reply area waits until the last post has loaded (see above).
if($rail):?>
<div id='cReplyArea'>
<?php endif;

// If the user can't reply, inform them with an error message.
if(($error=$this->canReply())!==true):
echo $this->eso->htmlMessage($error);

// If they can reply, show the reply area.
else:
?>
<?php if($this->conversation["locked"])echo $this->eso->htmlMessage("lockedButCanReply");?>
<hr/><div id='reply' class='p <?php if($this->eso->user["avatarAlignment"]!="none")echo $this->eso->user["avatarAlignment"]=="left"?"l":"r";?> c<?php echo $this->eso->user["color"];?>'>
<div class='parts'>

<div class='hdr'>
<div class='pInfo'><h3><?php echo !$this->conversation["id"]?$language["Start a conversation"]:$language["Post a reply"];?></h3></div>
<div class='controls'><?php echo implode(" ",$this->getEditControls("reply"));?></div>
</div>
<div class='body edit'>
<?php if($this->conversation["id"]):?><form action='<?php echo curLink();?>' method='post' enctype='multipart/form-data'><div><?php endif;?>
<input type='hidden' name='token' value='<?php echo $_SESSION["token"];?>'/>
<textarea cols='200' rows='20' id='reply-textarea' name='content' tabindex='30'><?php echo $this->conversation["draft"];?></textarea>
<div id='reply-preview' class='preview'></div>
<div class='editButtons'><?php 
echo $this->eso->skin->button(array("id"=>"saveDraft","name"=>"saveDraft","class"=>"fl","value"=>$language["Save draft"],"tabindex"=>50))," ",
	$this->eso->skin->button(array("id"=>"discardDraft","name"=>"discardDraft","class"=>"fl","value"=>$language["Discard draft"]))," ",
	$this->eso->skin->button(array("id"=>"postReply","name"=>"postReply","class"=>"big submit fr","value"=>$language["Submit post"],"tabindex"=>40));
?></div>
<?php $this->callHook("renderReplyArea");?>
<?php if($this->conversation["id"]):?></div></form><?php endif;?>
</div>

</div>
<?php if($this->eso->user["avatarAlignment"]!="none"):?><div class='avatar'><img src='<?php echo $this->eso->getAvatar($this->eso->user["memberId"],$this->eso->user["avatarFormat"],$this->eso->user["avatarAlignment"]=="left"?"l":"r");?>' alt=''/></div><?php endif;?><div class='clear'></div>
</div>

<?php endif;?>
<?php if($rail):?></div><?php // #cReplyArea ?>
</div><?php // #cMain ?>
<?php endif;?>
</div>

<script type='text/javascript'>Conversation.init();</script>

<?php if(!$this->conversation["id"]):?></form><?php endif;?>
<?php endif;?>
