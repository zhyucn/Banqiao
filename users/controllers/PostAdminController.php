<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use DateTimeImmutable;
use Throwable;
use Banqiao\System\AiImageGenerator;
use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\Csrf;
use Banqiao\System\Database;
use Banqiao\System\HtmlSanitizer;
use Banqiao\System\PostRepository;
use Banqiao\System\TermRepository;

/**
 * 后台文章管理。
 */
final class PostAdminController extends AdminBaseController
{
    public function index(): string
    {
        $status = query_str('status');
        if (!in_array($status, ['draft', 'published', 'scheduled'], true)) {
            $status = '';
        }
        $search = mb_substr(query_str('search'), 0, 80);
        $page = query_int('page', 1);
        $total = PostRepository::adminCount($status, $search);
        $pagination = pagination($total, 12, $page);
        $posts = PostRepository::adminPaginate($status, $search, $pagination['perPage'], $pagination['offset']);

        return $this->render('posts', [
            'posts' => $posts,
            'pagination' => $pagination,
            'status' => $status,
            'search' => $search,
            'counts' => [
                'all' => PostRepository::adminCount('', ''),
                'published' => PostRepository::adminCount('published', ''),
                'scheduled' => PostRepository::adminCount('scheduled', ''),
                'draft' => PostRepository::adminCount('draft', ''),
            ],
        ], '文章管理');
    }

    public function create(): string
    {
        return $this->renderForm(null, $this->emptyForm(), [], 200);
    }

    public function store(): string
    {
        return $this->persist(null);
    }

    public function edit(int $id): string
    {
        $post = PostRepository::findById($id);
        if ($post === null) {
            abort(404);
        }
        $tags = TermRepository::tagsForPost($id);
        $publishedTimestamp = strtotime((string) ($post['published_at'] ?? ''));

        return $this->renderForm($post, [
            'title' => (string) $post['title'],
            'slug' => (string) $post['slug'],
            'excerpt' => (string) $post['excerpt'],
            'content' => (string) $post['content'],
            'status' => (string) $post['status'],
            'pin_scope' => post_pin_scope($post),
            'published_at_date' => $publishedTimestamp !== false ? date('Y-m-d', $publishedTimestamp) : date('Y-m-d'),
            'published_at_time' => $publishedTimestamp !== false ? date('H:i', $publishedTimestamp) : date('H:i'),
            'category_id' => (int) ($post['category_id'] ?? 0),
            'allow_comments' => (int) $post['allow_comments'],
            'tags' => implode(', ', array_column($tags, 'name')),
        ], [], 200);
    }

    public function update(int $id): string
    {
        $post = PostRepository::findById($id);
        if ($post === null) {
            abort(404);
        }

        return $this->persist($post);
    }

    public function destroy(int $id): never
    {
        Csrf::requireValid();
        $post = PostRepository::findById($id);
        if ($post === null) {
            abort(404);
        }
        PostRepository::delete($id);
        flash('success', '文章《' . (string) $post['title'] . '》已删除。');
        redirect('/admin/posts');
    }

    /**
     * 新建或更新文章（含标签事务）。
     *
     * @param array<string, mixed>|null $existing
     */
    private function persist(?array $existing): string
    {
        Csrf::requireValid();

        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', post_str('title')));
        $excerpt = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', post_str('excerpt')));
        $contentInput = post_raw('content');
        $statusInput = post_str('status', 'published');
        $status = in_array($statusInput, ['draft', 'published'], true) ? $statusInput : 'published';
        $pinScopeInput = post_str('pin_scope', 'none');
        $pinScope = in_array($pinScopeInput, ['none', 'category', 'global'], true) ? $pinScopeInput : 'none';
        $categoryId = post_int('category_id');
        $categoryId = $categoryId !== null && $categoryId > 0 ? $categoryId : null;
        $allowComments = post_str('allow_comments') === '1' ? 1 : 0;
        $tagsInput = post_str('tags');
        $publishedDateInput = post_str('published_at_date');
        $publishedTimeInput = post_str('published_at_time');

        $form = [
            'title' => $title,
            'excerpt' => $excerpt,
            'content' => $contentInput,
            'status' => $status,
            'pin_scope' => $pinScope,
            'published_at_date' => $publishedDateInput,
            'published_at_time' => $publishedTimeInput,
            'category_id' => $categoryId ?? 0,
            'allow_comments' => $allowComments,
            'tags' => $tagsInput,
        ];
        $errors = [];

        if (mb_strlen($title) < 2 || mb_strlen($title) > 160) {
            $errors[] = '标题长度需为 2–160 个字符。';
        }

        $slug = $existing !== null ? (string) $existing['slug'] : PostRepository::nextSlug();
        $form['slug'] = $slug;

        if ($categoryId !== null && TermRepository::categoryById($categoryId) === null) {
            $errors[] = '所选分类不存在，请重新选择。';
            $categoryId = null;
            $form['category_id'] = 0;
        }
        if ($pinScope === 'category' && $categoryId === null) {
            $errors[] = '分类置顶需要先选择所属分类。';
        }

        $cleanContent = '';
        if (strlen($contentInput) > 900000) {
            $errors[] = '正文过长，最多约 300000 个字符。';
        } else {
            $cleanContent = HtmlSanitizer::clean($contentInput);
            $hasImage = str_contains($cleanContent, '<img ');
            if ($cleanContent === '' || (HtmlSanitizer::plainText($cleanContent) === '' && !$hasImage)) {
                $errors[] = '正文不能为空。';
            }
        }

        if (mb_strlen($excerpt) > 500) {
            $errors[] = '摘要不能超过 500 个字符。';
        }
        if ($excerpt === '' && $cleanContent !== '') {
            $excerpt = make_excerpt($cleanContent, 160);
            $form['excerpt'] = $excerpt;
        }

        $publishedAt = $existing !== null && (string) ($existing['published_at'] ?? '') !== ''
            ? (string) $existing['published_at']
            : null;
        if ($publishedDateInput !== '' || $publishedTimeInput !== '') {
            if ($publishedDateInput === '' || $publishedTimeInput === '') {
                $errors[] = '请完整填写文章日期与时间。';
            } else {
                $publishedInput = $publishedDateInput . ' ' . $publishedTimeInput;
                $parsedPublishedAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $publishedInput);
                if ($parsedPublishedAt === false || $parsedPublishedAt->format('Y-m-d H:i') !== $publishedInput) {
                    $errors[] = '文章日期格式不正确，请填写完整的年月日与时分。';
                } else {
                    $publishedAt = $parsedPublishedAt->format('Y-m-d H:i:s');
                }
            }
        }

        $tagNames = [];
        $parts = preg_split('/[,，]+/u', $tagsInput) ?: [];
        if (count($parts) > 40) {
            $errors[] = '标签数量过多，最多 8 个。';
            $parts = array_slice($parts, 0, 40);
        }
        foreach ($parts as $part) {
            $tagName = trim((string) preg_replace('/\s+/u', ' ', $part));
            if ($tagName === '') {
                continue;
            }
            if (mb_strlen($tagName) > 30) {
                $errors[] = '单个标签名称不能超过 30 个字符。';
                continue;
            }
            $tagKey = mb_strtolower($tagName);
            if (!array_key_exists($tagKey, $tagNames)) {
                $tagNames[$tagKey] = $tagName;
            }
        }
        if (count($tagNames) > 8) {
            $errors[] = '标签最多填写 8 个。';
        }

        if ($errors !== []) {
            http_response_code(422);

            return $this->renderForm($existing, $form, $errors, 422);
        }

        $now = now();
        if ($publishedAt === null) {
            $publishedAt = $now;
        }
        $data = [
            'category_id' => $categoryId,
            'title' => $title,
            'slug' => $slug,
            'excerpt' => $excerpt,
            'content' => $cleanContent,
            'status' => $status,
            'allow_comments' => $allowComments,
            'pin_scope' => $pinScope,
            'published_at' => $publishedAt,
            'updated_at' => $now,
        ];

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            if ($existing === null) {
                $data['user_id'] = (int) $this->adminUser['id'];
                $data['created_at'] = $now;
                $savedId = PostRepository::create($data);
            } else {
                $savedId = (int) $existing['id'];
                PostRepository::update($savedId, $data);
            }

            $tagIds = [];
            foreach ($tagNames as $tagName) {
                $tagIds[] = TermRepository::findOrCreateTag($tagName);
            }
            TermRepository::syncPostTags($savedId, $tagIds);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        flash('success', $existing === null ? '文章已创建。' : '文章已更新。');
        redirect('/admin/posts');
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyForm(): array
    {
        return [
            'title' => '',
            'slug' => '',
            'excerpt' => '',
            'content' => '',
            'status' => 'published',
            'pin_scope' => 'none',
            'published_at_date' => date('Y-m-d'),
            'published_at_time' => date('H:i'),
            'category_id' => 0,
            'allow_comments' => 1,
            'tags' => '',
        ];
    }

    /**
     * @param array<string, mixed>|null $post
     * @param array<string, mixed> $form
     * @param list<string> $errors
     */
    private function renderForm(?array $post, array $form, array $errors, int $status): string
    {
        if ($status === 422) {
            http_response_code(422);
        }

        return $this->render('post-form', [
            'post' => $post,
            'form' => $form,
            'errors' => $errors,
            'categories' => TermRepository::categories(),
            'allTags' => TermRepository::tags(),
            'uploadUrl' => url('/admin/upload?csrf=' . rawurlencode(Csrf::token())),
            'aiImageUrl' => AiImageGenerator::isEnabled()
                ? url('/admin/ai-image?csrf=' . rawurlencode(Csrf::token()))
                : '',
        ], $post === null ? '写文章' : '编辑文章');
    }

}
