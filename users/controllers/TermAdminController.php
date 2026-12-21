<?php

declare(strict_types=1);

namespace Banqiao\Users\Controllers;

use Banqiao\System\Controllers\AdminBaseController;
use Banqiao\System\Csrf;
use Banqiao\System\Database;
use Banqiao\System\HttpException;
use Banqiao\System\Slug;
use Banqiao\System\TermRepository;

/**
 * 后台分类与标签管理。
 */
final class TermAdminController extends AdminBaseController
{
    public function categories(?int $editId = null): string
    {
        return $this->renderCategories($editId, $this->categoryForm($editId), [], 200);
    }

    public function storeCategory(): string
    {
        return $this->saveCategory(null);
    }

    public function updateCategory(int $id): string
    {
        if (TermRepository::categoryById($id) === null) {
            abort(404);
        }

        return $this->saveCategory($id);
    }

    public function destroyCategory(int $id): never
    {
        Csrf::requireValid();
        if (TermRepository::categoryById($id) === null) {
            abort(404);
        }
        try {
            TermRepository::deleteCategory($id);
            flash('success', '分类已删除。');
        } catch (HttpException $exception) {
            flash('error', $exception->getMessage());
        }
        redirect('/admin/categories');
    }

    public function tags(?int $editId = null): string
    {
        return $this->renderTags($editId, $this->tagForm($editId), [], 200);
    }

    public function storeTag(): string
    {
        return $this->saveTag(null);
    }

    public function updateTag(int $id): string
    {
        if (TermRepository::tagById($id) === null) {
            abort(404);
        }

        return $this->saveTag($id);
    }

    public function destroyTag(int $id): never
    {
        Csrf::requireValid();
        if (TermRepository::tagById($id) === null) {
            abort(404);
        }
        TermRepository::deleteTag($id);
        flash('success', '标签已删除，相关文章中的关联也已移除。');
        redirect('/admin/tags');
    }

    /**
     * @param array<string, mixed> $form
     * @param list<string> $errors
     */
    private function renderCategories(?int $editId, array $form, array $errors, int $status): string
    {
        $editing = null;
        if ($editId !== null) {
            $editing = TermRepository::categoryById($editId);
            if ($editing === null) {
                abort(404);
            }
        }
        if ($status === 422) {
            http_response_code(422);
        }

        return $this->render('categories', [
            'categories' => TermRepository::categories(),
            'editing' => $editing,
            'form' => $form,
            'errors' => $errors,
            'flashes' => take_flashes(),
        ], $editId === null ? '分类管理' : '编辑分类');
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryForm(?int $id): array
    {
        if ($id === null) {
            return ['name' => '', 'slug' => '', 'description' => '', 'sort_order' => '0'];
        }
        $category = TermRepository::categoryById($id);
        if ($category === null) {
            abort(404);
        }

        return [
            'name' => (string) $category['name'],
            'slug' => (string) $category['slug'],
            'description' => (string) $category['description'],
            'sort_order' => (string) $category['sort_order'],
        ];
    }

    private function saveCategory(?int $id): string
    {
        Csrf::requireValid();
        $name = trim((string) preg_replace('/\s+/u', ' ', post_str('name')));
        $slugInput = strtolower(post_str('slug'));
        $description = trim((string) preg_replace('/\s+/u', ' ', post_str('description')));
        $sortRaw = post_str('sort_order', '0');
        $sortValue = filter_var($sortRaw === '' ? '0' : $sortRaw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => -999, 'max_range' => 999],
        ]);
        $form = [
            'name' => $name,
            'slug' => $slugInput,
            'description' => $description,
            'sort_order' => $sortRaw === '' ? '0' : $sortRaw,
        ];
        $errors = [];

        if (mb_strlen($name) < 1 || mb_strlen($name) > 40) {
            $errors[] = '分类名称长度需为 1–40 个字符。';
        }
        if (mb_strlen($description) > 200) {
            $errors[] = '分类描述不能超过 200 个字符。';
        }
        if ($sortValue === false) {
            $errors[] = '排序值需为 -999 到 999 之间的整数。';
            $sortValue = 0;
        }

        $slug = $slugInput;
        if ($slugInput === '') {
            $slug = Slug::unique(Database::pdo(), 'categories', Slug::make($name, 'cat'), $id);
        } elseif (!Slug::isValid($slugInput)) {
            $errors[] = 'URL 别名只能包含字母、数字和连字符。';
        } elseif (TermRepository::slugExists('categories', $slugInput, $id)) {
            $errors[] = '该 URL 别名已被其他分类使用。';
        }

        if ($errors !== []) {
            http_response_code(422);

            return $this->renderCategories($id, $form, $errors, 422);
        }

        if ($id === null) {
            TermRepository::createCategory($name, $slug, $description, (int) $sortValue);
            flash('success', '分类已创建。');
        } else {
            TermRepository::updateCategory($id, $name, $slug, $description, (int) $sortValue);
            flash('success', '分类已更新。');
        }
        redirect('/admin/categories');
    }

    /**
     * @param array<string, mixed> $form
     * @param list<string> $errors
     */
    private function renderTags(?int $editId, array $form, array $errors, int $status): string
    {
        $editing = null;
        if ($editId !== null) {
            $editing = TermRepository::tagById($editId);
            if ($editing === null) {
                abort(404);
            }
        }
        if ($status === 422) {
            http_response_code(422);
        }

        return $this->render('tags', [
            'tags' => TermRepository::tags(),
            'editing' => $editing,
            'form' => $form,
            'errors' => $errors,
            'flashes' => take_flashes(),
        ], $editId === null ? '标签管理' : '编辑标签');
    }

    /**
     * @return array<string, mixed>
     */
    private function tagForm(?int $id): array
    {
        if ($id === null) {
            return ['name' => '', 'slug' => ''];
        }
        $tag = TermRepository::tagById($id);
        if ($tag === null) {
            abort(404);
        }

        return ['name' => (string) $tag['name'], 'slug' => (string) $tag['slug']];
    }

    private function saveTag(?int $id): string
    {
        Csrf::requireValid();
        $name = trim((string) preg_replace('/\s+/u', ' ', post_str('name')));
        $slugInput = strtolower(post_str('slug'));
        $form = ['name' => $name, 'slug' => $slugInput];
        $errors = [];

        if (mb_strlen($name) < 1 || mb_strlen($name) > 30) {
            $errors[] = '标签名称长度需为 1–30 个字符。';
        } elseif (TermRepository::nameExists('tags', $name, $id)) {
            $errors[] = '同名标签已经存在。';
        }

        $slug = $slugInput;
        if ($slugInput === '') {
            $slug = Slug::unique(Database::pdo(), 'tags', Slug::make($name, 'tag'), $id);
        } elseif (!Slug::isValid($slugInput)) {
            $errors[] = 'URL 别名只能包含字母、数字和连字符。';
        } elseif (TermRepository::slugExists('tags', $slugInput, $id)) {
            $errors[] = '该 URL 别名已被其他标签使用。';
        }

        if ($errors !== []) {
            http_response_code(422);

            return $this->renderTags($id, $form, $errors, 422);
        }

        if ($id === null) {
            TermRepository::createTag($name, $slug);
            flash('success', '标签已创建。');
        } else {
            TermRepository::updateTag($id, $name, $slug);
            flash('success', '标签已更新。');
        }
        redirect('/admin/tags');
    }
}
