<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Banqiao\System\CommentRepository;
use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\Csrf;

/**
 * 后台评论审核。
 */
final class CommentAdminController extends AdminBaseController
{
    public function index(): string
    {
        $status = query_str('status');
        if (!in_array($status, ['pending', 'approved', 'spam'], true)) {
            $status = '';
        }
        $search = mb_substr(trim(query_str('search')), 0, 80);
        $page = query_int('page', 1);
        $total = CommentRepository::adminCount($status, $search);
        $pagination = pagination($total, 30, $page);
        $comments = CommentRepository::adminPaginate(
            $status,
            $search,
            $pagination['perPage'],
            $pagination['offset']
        );

        return $this->render('comments', [
            'comments' => $comments,
            'pagination' => $pagination,
            'status' => $status,
            'search' => $search,
            'counts' => CommentRepository::counts(),
        ], '评论管理');
    }

    public function updateStatus(int $id): never
    {
        Csrf::requireValid();
        $comment = CommentRepository::findById($id);
        if ($comment === null) {
            abort(404);
        }
        $status = post_str('status');
        if (!in_array($status, ['pending', 'approved', 'spam'], true)) {
            abort(422, '无效的评论状态。');
        }
        CommentRepository::updateStatus($id, $status);
        $labels = ['pending' => '待审核', 'approved' => '已通过', 'spam' => '垃圾评论'];
        flash('success', '评论已标记为“' . $labels[$status] . '”。');
        redirect(return_to('/admin/comments'));
    }

    public function destroy(int $id): never
    {
        Csrf::requireValid();
        $comment = CommentRepository::findById($id);
        if ($comment === null) {
            abort(404);
        }
        CommentRepository::delete($id);
        flash('success', '评论已删除。');
        redirect(return_to('/admin/comments'));
    }
}
