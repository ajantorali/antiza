<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Url;
use Throwable;
use App\Helpers\Response;

final class ProductController extends Controller
{
    private const MAX_PRODUCT_IMAGE_BYTES = 5242880;

    public function index(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.view');

        $search = trim((string) ($_GET['q'] ?? ''));
        $this->render('products/index', [
            'business' => $business,
            'products' => $this->fetchProducts($business, $search),
            'search' => $search,
            'error' => null,
        ]);
    }

    public function newProductForm(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.create');
        $this->render('products/form', [
            'business' => $business,
            'product' => null,
            'isEdit' => false,
            'formValues' => [],
            'images' => [],
            'variants' => [],
            'baseUnits' => $this->loadBaseUnits((int) $business['id']),
            ...$this->loadProductClassifications((int) $business['id']),
            'error' => null,
        ]);
    }

    public function edit(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.update');
        $productId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($productId === false || $productId === null || $productId <= 0) {
            Response::redirect(Url::to('/products'));
        }

        $productQuery = $this->db->prepare(
            'SELECT * FROM products
             WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL'
        );
        $productQuery->execute(['id' => $productId, 'business_id' => $business['id']]);
        $product = $productQuery->fetch();
        if (!$product) {
            http_response_code(404);
            Response::html('Product not found.', 404);
            return;
        }

        $imageQuery = $this->db->prepare(
            'SELECT id,file_path,color_name,size_name,sort_order
             FROM product_images
             WHERE product_id=:product_id AND business_id=:business_id
             ORDER BY sort_order,id'
        );
        $imageQuery->execute(['product_id' => $productId, 'business_id' => $business['id']]);
        $variantQuery = $this->db->prepare(
            'SELECT pv.id,pv.sku,pv.barcode,pv.attribute_combination_json,pv.purchase_price,pv.selling_price,pv.status,
                    w.id AS warehouse_id,w.name AS warehouse_name,
                    sl.quantity,sl.reserved_quantity,sl.quantity-sl.reserved_quantity AS available_quantity
             FROM product_variants pv
             LEFT JOIN stock_levels sl ON sl.variant_id=pv.id AND sl.business_id=pv.business_id
             LEFT JOIN warehouses w ON w.id=sl.warehouse_id AND w.business_id=sl.business_id
             WHERE pv.business_id=:business_id AND pv.product_id=:product_id AND pv.deleted_at IS NULL
             ORDER BY pv.sku,w.name'
        );
        $variantQuery->execute(['business_id' => $business['id'], 'product_id' => $productId]);
        $baseUnits = $this->loadBaseUnits((int) $business['id']);
        $primaryWarehouseQuery = $this->db->prepare(
            'SELECT id,name FROM warehouses WHERE business_id=:business_id AND status="active" ORDER BY id LIMIT 1'
        );
        $primaryWarehouseQuery->execute(['business_id' => $business['id']]);
        $primaryWarehouse = $primaryWarehouseQuery->fetch() ?: [];
        $primaryWarehouseId = (int) ($primaryWarehouse['id'] ?? 0);
        $matrixData = $this->loadVariantMatrixData(
            (int) $business['id'],
            (int) $productId,
            $baseUnits,
            $primaryWarehouseId
        );
        $matrixData['primaryWarehouseName'] = (string) ($primaryWarehouse['name'] ?? '');

        $this->render('products/form', [
            'business' => $business,
            'product' => $product,
            'isEdit' => true,
            'images' => $imageQuery->fetchAll(),
            'variants' => $variantQuery->fetchAll(),
            'baseUnits' => $baseUnits,
            ...$this->loadProductClassifications((int) $business['id']),
            ...$matrixData,
            'error' => null,
        ]);
    }

    public function baseUnits(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.view');
        $this->render('products/base-units', [
            'business' => $business,
            'baseUnits' => $this->loadBaseUnits((int) $business['id']),
            ...$this->loadProductClassifications((int) $business['id']),
            'taxonomyError' => (string) ($_SESSION['product_taxonomy_error'] ?? ''),
            'taxonomySuccess' => (string) ($_SESSION['product_taxonomy_success'] ?? ''),
            'error' => null,
        ]);
        unset($_SESSION['product_taxonomy_error'], $_SESSION['product_taxonomy_success']);
    }

    private function fetchProducts(array $business, string $search = ''): array
    {
        $statement = $this->db->prepare(
            'SELECT p.id,p.name,p.code,p.website_url,p.category_id,p.brand_id,p.selling_price,p.discount_price,p.unit,p.status,
                    (SELECT c.name FROM categories c WHERE c.id=p.category_id AND c.business_id=p.business_id) AS category_name,
                    (SELECT b.name FROM brands b WHERE b.id=p.brand_id AND b.business_id=p.business_id) AS brand_name,
                    COALESCE(
                      (SELECT pi.file_path FROM product_images pi
                       WHERE pi.business_id=p.business_id AND pi.product_id=p.id
                       ORDER BY pi.sort_order,pi.id LIMIT 1),
                      (SELECT vi.file_path
                       FROM variant_images vi
                       INNER JOIN product_variants image_variant
                         ON image_variant.id=vi.variant_id AND image_variant.business_id=vi.business_id
                       WHERE vi.business_id=p.business_id AND image_variant.product_id=p.id
                       ORDER BY vi.sort_order,vi.id LIMIT 1)
                    ) AS image_path,
                    COUNT(DISTINCT v.id) AS variants,
                    COALESCE(SUM(s.quantity - s.reserved_quantity), 0) AS available_stock
             FROM products p
             LEFT JOIN product_variants v ON v.product_id = p.id AND v.business_id = p.business_id AND v.deleted_at IS NULL
             LEFT JOIN stock_levels s ON s.variant_id = v.id AND s.business_id = p.business_id
             WHERE p.business_id = :business_id AND p.deleted_at IS NULL
               AND (:search_name = "" OR p.name LIKE :search_name_like OR p.code LIKE :search_code_like
                 OR EXISTS (SELECT 1 FROM categories c WHERE c.id=p.category_id AND c.business_id=p.business_id AND c.name LIKE :search_category_like)
                 OR EXISTS (SELECT 1 FROM brands b WHERE b.id=p.brand_id AND b.business_id=p.business_id AND b.name LIKE :search_brand_like))
             GROUP BY p.id
             ORDER BY p.created_at DESC'
        );
        $searchLike = '%' . $search . '%';
        $statement->execute([
            'business_id' => $business['id'],
            'search_name' => $search,
            'search_name_like' => $searchLike,
            'search_code_like' => $searchLike,
            'search_category_like' => $searchLike,
            'search_brand_like' => $searchLike,
        ]);
        return $statement->fetchAll();
    }

    private function loadProductClassifications(int $businessId): array
    {
        $categories = $this->db->prepare(
            'SELECT c.id,c.name,c.parent_id,p.name AS parent_name FROM categories c
             LEFT JOIN categories p ON p.id=c.parent_id AND p.business_id=c.business_id
             WHERE c.business_id=:business_id AND c.status="active" AND c.deleted_at IS NULL
             ORDER BY COALESCE(p.name,c.name),c.parent_id IS NOT NULL,c.name'
        );
        $categories->execute(['business_id' => $businessId]);
        $brands = $this->db->prepare(
            'SELECT id,name FROM brands WHERE business_id=:business_id AND status="active" AND deleted_at IS NULL ORDER BY name'
        );
        $brands->execute(['business_id' => $businessId]);
        return ['categories' => $categories->fetchAll(), 'brands' => $brands->fetchAll()];
    }

    private function optionalClassificationId(mixed $rawId, string $table, int $businessId): int|null|false
    {
        if ($rawId === null || $rawId === '') {
            return null;
        }
        if (!in_array($table, ['categories', 'brands'], true)) {
            return false;
        }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return false;
        }
        $query = $this->db->prepare(
            'SELECT id FROM ' . $table . ' WHERE id=:id AND business_id=:business_id AND status="active" AND deleted_at IS NULL LIMIT 1'
        );
        $query->execute(['id' => $id, 'business_id' => $businessId]);
        return $query->fetchColumn() ? (int) $id : false;
    }

    public function saveTaxonomy(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.create');
        $returnPath = (string) ($_POST['return_to'] ?? '') === 'base-units' ? '/base-units' : '/products';
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['product_taxonomy_error'] = 'Your session expired. Please try again.';
            Response::redirect(Url::to($returnPath));
            return;
        }
        $type = (string) ($_POST['taxonomy_type'] ?? '');
        $name = trim((string) ($_POST['name'] ?? ''));
        if (!in_array($type, ['category', 'brand'], true) || $name === '' || mb_strlen($name, 'UTF-8') > 150
            || preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
            $_SESSION['product_taxonomy_error'] = 'Enter a valid brand or category name (up to 150 characters).';
            Response::redirect(Url::to($returnPath));
            return;
        }
        $businessId = (int) $business['id'];
        $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($name, 'UTF-8'));
        $slug = trim((string) $slug, '-');
        if ($slug === '') {
            $slug = 'item-' . bin2hex(random_bytes(4));
        }
        try {
            if ($type === 'category') {
                $parentId = $this->optionalClassificationId($_POST['parent_id'] ?? '', 'categories', $businessId);
                if ($parentId === false) {
                    throw new \RuntimeException('Choose a valid parent category.');
                }
                $insert = $this->db->prepare('INSERT INTO categories (business_id,parent_id,name,slug) VALUES (:business_id,:parent_id,:name,:slug)');
                $insert->execute(['business_id' => $businessId, 'parent_id' => $parentId, 'name' => $name, 'slug' => $slug]);
            } else {
                $insert = $this->db->prepare('INSERT INTO brands (business_id,name,slug) VALUES (:business_id,:name,:slug)');
                $insert->execute(['business_id' => $businessId, 'name' => $name, 'slug' => $slug]);
            }
            $_SESSION['product_taxonomy_success'] = ucfirst($type) . ' added.';
        } catch (\RuntimeException $error) {
            $_SESSION['product_taxonomy_error'] = $error->getMessage();
        } catch (\PDOException $error) {
            if ($error->getCode() !== '23000') {
                throw $error;
            }
            $_SESSION['product_taxonomy_error'] = 'A ' . $type . ' with that name already exists.';
        }
        Response::redirect(Url::to($returnPath));
    }

    public function create(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.create');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->showProductFormError($business, 'Your session expired. Please try again.', null);
            return;
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $code = trim((string) ($_POST['code'] ?? ''));
        $websiteUrl = trim((string) ($_POST['website_url'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $purchasePrice = trim((string) ($_POST['purchase_price'] ?? ''));
        $sellingPrice = trim((string) ($_POST['selling_price'] ?? ''));
        $discountPrice = trim((string) ($_POST['discount_price'] ?? ''));
        $unit = trim((string) ($_POST['unit'] ?? 'pcs'));
        $weight = trim((string) ($_POST['weight'] ?? ''));
        $openingStock = trim((string) ($_POST['opening_stock'] ?? '0'));
        $status = (string) ($_POST['status'] ?? 'active');
        $categoryId = $this->optionalClassificationId($_POST['category_id'] ?? '', 'categories', (int) $business['id']);
        $brandId = $this->optionalClassificationId($_POST['brand_id'] ?? '', 'brands', (int) $business['id']);
        if ($categoryId === false || $brandId === false) {
            $this->showProductFormError($business, 'Choose a category and brand that belong to this business.', null);
            return;
        }
        if (
            $name === '' || strlen($name) > 180 || $sku === '' || strlen($sku) > 100
            || ($code !== '' && strlen($code) > 80)
            || !$this->isDecimal($purchasePrice) || !$this->isDecimal($sellingPrice)
            || ($discountPrice !== '' && !$this->isDecimal($discountPrice))
            || ($weight !== '' && !$this->isDecimal($weight))
            || !$this->isDecimal($openingStock)
            || $unit === '' || strlen($unit) > 30 || strlen($description) > 10000
            || !in_array($status, ['active', 'inactive', 'archived'], true)
        ) {
            $this->showProductFormError($business, 'Check the product name, SKU, prices, unit, status, and stock values.', null);
            return;
        }
        if (strlen($websiteUrl) > 2048) {
            $this->showProductFormError($business, 'Website link must be 2,048 characters or fewer.', null);
            return;
        }

        try {
            $websiteUrl = $this->normalizeWebsiteUrl($websiteUrl);
            $imageUploads = $this->validateProductImages($_FILES['images'] ?? null);
            [$imageColor, $imageSize] = $this->resolveImageDimensions(
                (int) $business['id'],
                $_POST['color_value_id'] ?? '',
                $_POST['size_value_id'] ?? ''
            );
        } catch (\RuntimeException $error) {
            $this->showProductFormError($business, $error->getMessage(), null);
            return;
        }

        $businessId = (int) $business['id'];
        $storedImagePaths = [];
        $this->db->beginTransaction();
        try {
            $warehouseQuery = $this->db->prepare(
                'SELECT id FROM warehouses WHERE business_id = :business_id AND status = "active" ORDER BY id LIMIT 1'
            );
            $warehouseQuery->execute(['business_id' => $businessId]);
            $warehouseId = $warehouseQuery->fetchColumn();
            if (!$warehouseId) {
                throw new \RuntimeException('No active warehouse is configured for this business.');
            }

            $product = $this->db->prepare(
                'INSERT INTO products
                 (business_id,category_id,brand_id,name,code,website_url,description,purchase_price,selling_price,discount_price,unit,weight,status)
                 VALUES
                 (:business_id,:category_id,:brand_id,:name,:code,:website_url,:description,:purchase_price,:selling_price,:discount_price,:unit,:weight,:status)'
            );
            $product->execute([
                'business_id' => $businessId,
                'category_id' => $categoryId,
                'brand_id' => $brandId,
                'name' => $name,
                'code' => $code === '' ? null : $code,
                'website_url' => $websiteUrl,
                'description' => $description === '' ? null : $description,
                'purchase_price' => $purchasePrice,
                'selling_price' => $sellingPrice,
                'discount_price' => $discountPrice === '' ? null : $discountPrice,
                'unit' => $unit,
                'weight' => $weight === '' ? null : $weight,
                'status' => $status,
            ]);
            $productId = (int) $this->db->lastInsertId();

            $variant = $this->db->prepare(
                'INSERT INTO product_variants
                 (business_id,product_id,sku,purchase_price,selling_price,discount_price)
                 VALUES (:business_id,:product_id,:sku,:purchase_price,:selling_price,:discount_price)'
            );
            $variant->execute([
                'business_id' => $businessId,
                'product_id' => $productId,
                'sku' => $sku,
                'purchase_price' => $purchasePrice,
                'selling_price' => $sellingPrice,
                'discount_price' => $discountPrice === '' ? null : $discountPrice,
            ]);
            $variantId = (int) $this->db->lastInsertId();

            $stock = $this->db->prepare(
                'INSERT INTO stock_levels (business_id, warehouse_id, variant_id, quantity)
                 VALUES (:business_id, :warehouse_id, :variant_id, :quantity)'
            );
            $stock->execute([
                'business_id' => $businessId,
                'warehouse_id' => $warehouseId,
                'variant_id' => $variantId,
                'quantity' => $openingStock,
            ]);

            if ((float) $openingStock > 0) {
                $movement = $this->db->prepare(
                    'INSERT INTO stock_movements
                     (business_id, warehouse_id, variant_id, movement_type, quantity_delta, balance_after, notes, created_by)
                     VALUES (:business_id, :warehouse_id, :variant_id, "stock_in", :quantity, :balance, "Opening stock", :created_by)'
                );
                $movement->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $warehouseId,
                    'variant_id' => $variantId,
                    'quantity' => $openingStock,
                    'balance' => $openingStock,
                    'created_by' => $userId,
                ]);
            }

            $image = $this->db->prepare(
                'INSERT INTO product_images (business_id,product_id,color_name,size_name,file_path,sort_order)
                 VALUES (:business_id,:product_id,:color_name,:size_name,:file_path,:sort_order)'
            );
            foreach ($imageUploads as $sortOrder => $imageUpload) {
                $storedImagePath = $this->storeProductImage($imageUpload);
                $storedImagePaths[] = $storedImagePath;
                $image->execute([
                    'business_id' => $businessId,
                    'product_id' => $productId,
                    'color_name' => $imageColor === '' ? null : $imageColor,
                    'size_name' => $imageSize === '' ? null : $imageSize,
                    'file_path' => $storedImagePath,
                    'sort_order' => $sortOrder,
                ]);
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            foreach ($storedImagePaths as $storedImagePath) {
                $this->removeProductImage($storedImagePath);
            }
            if ($error instanceof \PDOException && $error->getCode() === '23000') {
                $this->showProductFormError($business, 'That product code or SKU is already in use in this business.', null);
                return;
            }
            throw $error;
        }

        \App\Helpers\Response::redirect(Url::to('/products'));
    }

    public function update(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.update');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->showProductFormError($business, 'Your session expired. Please try again.', filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT) ?: null);
            return;
        }

        $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = trim((string) ($_POST['code'] ?? ''));
        $websiteUrl = trim((string) ($_POST['website_url'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $purchasePrice = trim((string) ($_POST['purchase_price'] ?? ''));
        $sellingPrice = trim((string) ($_POST['selling_price'] ?? ''));
        $discountPrice = trim((string) ($_POST['discount_price'] ?? ''));
        $unit = trim((string) ($_POST['unit'] ?? 'pcs'));
        $weight = trim((string) ($_POST['weight'] ?? ''));
        $status = (string) ($_POST['status'] ?? '');
        $categoryId = $this->optionalClassificationId($_POST['category_id'] ?? '', 'categories', (int) $business['id']);
        $brandId = $this->optionalClassificationId($_POST['brand_id'] ?? '', 'brands', (int) $business['id']);
        if ($categoryId === false || $brandId === false) {
            $this->showProductFormError($business, 'Choose a category and brand that belong to this business.', (int) $productId);
            return;
        }
        if (
            $productId === false || $productId === null || $productId <= 0
            || $name === '' || strlen($name) > 180 || ($code !== '' && strlen($code) > 80)
            || strlen($websiteUrl) > 2048 || strlen($description) > 10000
            || !$this->isDecimal($purchasePrice) || !$this->isDecimal($sellingPrice)
            || ($discountPrice !== '' && !$this->isDecimal($discountPrice))
            || ($weight !== '' && !$this->isDecimal($weight))
            || $unit === '' || strlen($unit) > 30
            || !in_array($status, ['active', 'inactive', 'archived'], true)
        ) {
            $this->showProductFormError($business, 'Check the product name, code, prices, unit, status, and other details.', (int) $productId);
            return;
        }

        try {
            $websiteUrl = $this->normalizeWebsiteUrl($websiteUrl);
            $imageUploads = $this->validateProductImages($_FILES['images'] ?? null);
            [$imageColor, $imageSize] = $this->resolveImageDimensions(
                (int) $business['id'],
                $_POST['color_value_id'] ?? '',
                $_POST['size_value_id'] ?? ''
            );
        } catch (\RuntimeException $error) {
            $this->showProductFormError($business, $error->getMessage(), (int) $productId);
            return;
        }

        $businessId = (int) $business['id'];
        $storedImagePaths = [];
        $this->db->beginTransaction();
        try {
            $productCheck = $this->db->prepare(
                'SELECT id FROM products
                 WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL FOR UPDATE'
            );
            $productCheck->execute(['id' => $productId, 'business_id' => $businessId]);
            if (!$productCheck->fetchColumn()) {
                throw new \RuntimeException('Product not found in this business.');
            }

            $productUpdate = $this->db->prepare(
                'UPDATE products
                 SET category_id=:category_id,brand_id=:brand_id,name=:name,code=:code,website_url=:website_url,description=:description,
                     purchase_price=:purchase_price,selling_price=:selling_price,
                     discount_price=:discount_price,unit=:unit,weight=:weight,status=:status
                 WHERE id=:id AND business_id=:business_id'
            );
            $productUpdate->execute([
                'category_id' => $categoryId,
                'brand_id' => $brandId,
                'name' => $name,
                'code' => $code === '' ? null : $code,
                'website_url' => $websiteUrl,
                'description' => $description === '' ? null : $description,
                'purchase_price' => $purchasePrice,
                'selling_price' => $sellingPrice,
                'discount_price' => $discountPrice === '' ? null : $discountPrice,
                'unit' => $unit,
                'weight' => $weight === '' ? null : $weight,
                'status' => $status,
                'id' => $productId,
                'business_id' => $businessId,
            ]);
            $variantPricesUpdate = $this->db->prepare(
                'UPDATE product_variants
                 SET purchase_price=:purchase_price,selling_price=:selling_price,discount_price=:discount_price
                 WHERE product_id=:product_id AND business_id=:business_id AND deleted_at IS NULL'
            );
            $variantPricesUpdate->execute([
                'purchase_price' => $purchasePrice,
                'selling_price' => $sellingPrice,
                'discount_price' => $discountPrice === '' ? null : $discountPrice,
                'product_id' => $productId,
                'business_id' => $businessId,
            ]);

            if ($imageUploads) {
                $sortQuery = $this->db->prepare(
                    'SELECT COALESCE(MAX(sort_order),-1)+1 FROM product_images
                     WHERE business_id=:business_id AND product_id=:product_id'
                );
                $sortQuery->execute(['business_id' => $businessId, 'product_id' => $productId]);
                $sortOrder = (int) $sortQuery->fetchColumn();
                $imageInsert = $this->db->prepare(
                    'INSERT INTO product_images (business_id,product_id,color_name,size_name,file_path,sort_order)
                     VALUES (:business_id,:product_id,:color_name,:size_name,:file_path,:sort_order)'
                );
                foreach ($imageUploads as $imageUpload) {
                    $storedImagePath = $this->storeProductImage($imageUpload);
                    $storedImagePaths[] = $storedImagePath;
                    $imageInsert->execute([
                        'business_id' => $businessId,
                        'product_id' => $productId,
                        'color_name' => $imageColor === '' ? null : $imageColor,
                        'size_name' => $imageSize === '' ? null : $imageSize,
                        'file_path' => $storedImagePath,
                        'sort_order' => $sortOrder++,
                    ]);
                }
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            foreach ($storedImagePaths as $storedImagePath) {
                $this->removeProductImage($storedImagePath);
            }
            if ($error instanceof \PDOException && $error->getCode() === '23000') {
                $this->showProductFormError($business, 'That product code is already in use in this business.', (int) $productId);
                return;
            }
            if ($error instanceof \RuntimeException) {
                $this->showProductFormError($business, $error->getMessage(), (int) $productId);
                return;
            }
            throw $error;
        }

        Response::redirect(Url::to('/products/edit?id=' . $productId));
    }

    public function deleteImage(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.update');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/products'));
        }
        $imageId = filter_var($_POST['image_id'] ?? null, FILTER_VALIDATE_INT);
        $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        if ($imageId === false || $imageId === null || $productId === false || $productId === null) {
            Response::redirect(Url::to('/products'));
        }

        $imageQuery = $this->db->prepare(
            'SELECT file_path FROM product_images
             WHERE id=:id AND product_id=:product_id AND business_id=:business_id'
        );
        $imageQuery->execute([
            'id' => $imageId,
            'product_id' => $productId,
            'business_id' => $business['id'],
        ]);
        $filePath = $imageQuery->fetchColumn();
        if (is_string($filePath)) {
            $delete = $this->db->prepare(
                'DELETE FROM product_images
                 WHERE id=:id AND product_id=:product_id AND business_id=:business_id'
            );
            $delete->execute([
                'id' => $imageId,
                'product_id' => $productId,
                'business_id' => $business['id'],
            ]);
            if ($delete->rowCount() > 0) {
                $this->removeProductImage($filePath);
            }
        }
        Response::redirect(Url::to('/products/edit?id=' . $productId));
    }

    public function gallery(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.view');

        $galleryColumnsQuery = $this->db->prepare('SELECT setting_value FROM business_settings WHERE business_id=:business_id AND setting_key="gallery_columns" LIMIT 1');
        $galleryColumnsQuery->execute(['business_id' => (int) $business['id']]);
        $galleryColumns = (int) ($galleryColumnsQuery->fetchColumn() ?: 4);

        $productQuery = $this->db->prepare(
            'SELECT p.id,p.name,p.code,p.website_url,p.description,p.selling_price,p.discount_price,
                    (SELECT c.name FROM categories c WHERE c.id=p.category_id AND c.business_id=p.business_id) AS category_name,
                    (SELECT b.name FROM brands b WHERE b.id=p.brand_id AND b.business_id=p.business_id) AS brand_name
             FROM products p
             WHERE p.business_id=:business_id AND p.deleted_at IS NULL AND p.status="active"
             ORDER BY p.created_at DESC'
        );
        $productQuery->execute(['business_id' => $business['id']]);
        $products = [];
        foreach ($productQuery->fetchAll() as $product) {
            $product['images'] = [];
            $product['colors'] = [];
            $product['variants'] = [];
            $products[(int) $product['id']] = $product;
        }

        if ($products) {
            $imageQuery = $this->db->prepare(
                'SELECT product_id,file_path,color_name,size_name,sort_order,id
                 FROM product_images
                 WHERE business_id=:business_id
                 ORDER BY sort_order,id'
            );
            $imageQuery->execute(['business_id' => $business['id']]);
            foreach ($imageQuery->fetchAll() as $image) {
                $productId = (int) $image['product_id'];
                if (!isset($products[$productId])) {
                    continue;
                }
                $products[$productId]['images'][] = [
                    'file_path' => $image['file_path'],
                    'color_name' => $image['color_name'],
                    'size_name' => $image['size_name'],
                ];
                $this->addProductColor($products[$productId]['colors'], $image['color_name']);
            }

            $legacyImageQuery = $this->db->prepare(
                'SELECT pv.product_id,vi.file_path,pv.attribute_combination_json
                 FROM variant_images vi
                 INNER JOIN product_variants pv
                   ON pv.id=vi.variant_id AND pv.business_id=vi.business_id
                 WHERE vi.business_id=:business_id
                 ORDER BY vi.sort_order,vi.id'
            );
            $legacyImageQuery->execute(['business_id' => $business['id']]);
            foreach ($legacyImageQuery->fetchAll() as $image) {
                $productId = (int) $image['product_id'];
                if (!isset($products[$productId])) {
                    continue;
                }
                $color = $this->colorFromCombination($image['attribute_combination_json']);
                $products[$productId]['images'][] = [
                    'file_path' => $image['file_path'],
                    'color_name' => $color,
                    'size_name' => $this->sizeFromCombination($image['attribute_combination_json']),
                ];
                $this->addProductColor($products[$productId]['colors'], $color);
            }

            $variantQuery = $this->db->prepare(
                'SELECT pv.id,pv.product_id,pv.sku,pv.selling_price,pv.attribute_combination_json,
                        COALESCE(SUM(sl.quantity),0) AS on_hand,
                        COALESCE(SUM(sl.reserved_quantity),0) AS reserved,
                        COALESCE(SUM(sl.quantity-sl.reserved_quantity),0) AS available
                 FROM product_variants pv
                 LEFT JOIN stock_levels sl ON sl.business_id=pv.business_id AND sl.variant_id=pv.id
                 WHERE pv.business_id=:business_id AND pv.deleted_at IS NULL AND pv.status="active"
                 GROUP BY pv.id,pv.product_id,pv.sku,pv.selling_price,pv.attribute_combination_json
                 ORDER BY pv.product_id,pv.sku'
            );
            $variantQuery->execute(['business_id' => $business['id']]);
            foreach ($variantQuery->fetchAll() as $variant) {
                $productId = (int) $variant['product_id'];
                if (isset($products[$productId])) {
                    $variant['color_name']=$this->colorFromCombination($variant['attribute_combination_json']);
                    $variant['size_name']=$this->sizeFromCombination($variant['attribute_combination_json']);
                    $products[$productId]['variants'][]=$variant;
                    $this->addProductColor(
                        $products[$productId]['colors'],
                        $variant['color_name']
                    );
                }
            }
        }

        $this->render('products/gallery', [
            'business' => $business,
            'products' => array_values($products),
            'galleryColumns' => max(1, min(6, $galleryColumns)),
        ]);
    }

    public function addImages(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.update');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->showError($business, 'Your session expired. Please try again.');
            return;
        }

        $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        if ($productId === false || $productId === null) {
            $this->showError($business, 'Select a product.');
            return;
        }
        try {
            $imageUploads = $this->validateProductImages($_FILES['images'] ?? null);
            [$colorName, $sizeName] = $this->resolveImageDimensions(
                (int) $business['id'],
                $_POST['color_value_id'] ?? '',
                $_POST['size_value_id'] ?? ''
            );
        } catch (\RuntimeException $error) {
            $this->showError($business, $error->getMessage());
            return;
        }
        if (!$imageUploads) {
            $this->showError($business, 'Choose at least one product image to upload.');
            return;
        }

        $businessId = (int) $business['id'];
        $storedImagePaths = [];
        $this->db->beginTransaction();
        try {
            $productQuery = $this->db->prepare(
                'SELECT id FROM products
                 WHERE id=:product_id AND business_id=:business_id AND deleted_at IS NULL'
            );
            $productQuery->execute(['product_id' => $productId, 'business_id' => $businessId]);
            if (!$productQuery->fetchColumn()) {
                throw new \RuntimeException('Product not found in this business.');
            }

            $sortQuery = $this->db->prepare(
                'SELECT COALESCE(MAX(sort_order),-1)+1
                 FROM product_images WHERE business_id=:business_id AND product_id=:product_id'
            );
            $sortQuery->execute(['business_id' => $businessId, 'product_id' => $productId]);
            $sortOrder = (int) $sortQuery->fetchColumn();
            $imageInsert = $this->db->prepare(
                'INSERT INTO product_images (business_id,product_id,color_name,size_name,file_path,sort_order)
                 VALUES (:business_id,:product_id,:color_name,:size_name,:file_path,:sort_order)'
            );
            foreach ($imageUploads as $imageUpload) {
                $storedImagePath = $this->storeProductImage($imageUpload);
                $storedImagePaths[] = $storedImagePath;
                $imageInsert->execute([
                    'business_id' => $businessId,
                    'product_id' => $productId,
                    'color_name' => $colorName === '' ? null : $colorName,
                    'size_name' => $sizeName === '' ? null : $sizeName,
                    'file_path' => $storedImagePath,
                    'sort_order' => $sortOrder++,
                ]);
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            foreach ($storedImagePaths as $storedImagePath) {
                $this->removeProductImage($storedImagePath);
            }
            if ($error instanceof \RuntimeException) {
                $this->showError($business, $error->getMessage());
                return;
            }
            throw $error;
        }

        Response::redirect(Url::to('/products/edit?id=' . $productId));
    }

    public function createAttribute(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.create');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->showBaseUnitError($business, 'Your session expired. Please try again.');
            return;
        }

        $name = trim((string) ($_POST['attribute_name'] ?? ''));
        $values = preg_split('/[,\r\n]+/', (string) ($_POST['attribute_values'] ?? '')) ?: [];
        $values = array_values(array_filter(array_unique(array_map(
            static fn (string $value): string => trim($value),
            $values
        ))));
        if ($name === '' || strlen($name) > 100 || count($values) === 0 || count($values) > 100) {
            $this->showBaseUnitError($business, 'Enter a base unit name and at least one value.');
            return;
        }

        $this->db->beginTransaction();
        try {
            $attribute = $this->db->prepare(
                'INSERT INTO product_attributes (business_id, name)
                 VALUES (:business_id, :name)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
            );
            $attribute->execute(['business_id' => (int) $business['id'], 'name' => $name]);
            $attributeId = (int) $this->db->lastInsertId();

            $insertValue = $this->db->prepare(
                'INSERT INTO attribute_values (attribute_id, value)
                 VALUES (:attribute_id, :value)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
            );
            foreach ($values as $value) {
                if (strlen($value) > 100) {
                    throw new \InvalidArgumentException('Base unit values must be 100 characters or fewer.');
                }
                $insertValue->execute(['attribute_id' => $attributeId, 'value' => $value]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($error instanceof \InvalidArgumentException) {
                $this->showBaseUnitError($business, $error->getMessage());
                return;
            }
            throw $error;
        }

        \App\Helpers\Response::redirect(Url::to('/base-units'));
    }

    public function createVariants(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.create');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->showBaseUnitError($business, 'Your session expired. Please try again.');
            return;
        }

        $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
        $attributeInput = $_POST['attributes'] ?? '';
        $skuPrefix = trim((string) ($_POST['sku_prefix'] ?? ''));
        $initialStock = trim((string) ($_POST['variant_opening_stock'] ?? '0'));
        $stockMatrix = $_POST['stock_matrix'] ?? [];
        $matrixPurchasePrice = $_POST['matrix_purchase_price'] ?? null;
        $matrixSellingPrice = $_POST['matrix_selling_price'] ?? null;
        $matrixDiscountPrice = $_POST['matrix_discount_price'] ?? null;

        if (
            $productId === false || $productId === null
            || (!is_array($attributeInput) && trim((string) $attributeInput) === '') || strlen($skuPrefix) > 30
            || !$this->isDecimal($initialStock) || !is_array($stockMatrix) || count($stockMatrix) > 500
            || ($matrixPurchasePrice !== null && (!is_scalar($matrixPurchasePrice) || !$this->isDecimal((string) $matrixPurchasePrice)))
            || ($matrixSellingPrice !== null && (!is_scalar($matrixSellingPrice) || !$this->isDecimal((string) $matrixSellingPrice)))
            || ($matrixDiscountPrice !== null && (
                !is_scalar($matrixDiscountPrice)
                || ((string) $matrixDiscountPrice !== '' && !$this->isDecimal((string) $matrixDiscountPrice))
            ))
        ) {
            $this->showProductFormError($business, 'Select a product and enter valid attribute options, prices and stock quantities.', (int) $productId);
            return;
        }
        foreach ($stockMatrix as $key => $quantity) {
            if (
                !is_string($key) || preg_match('/\A[1-9][0-9]*_[1-9][0-9]*(?:__[1-9][0-9]*_[1-9][0-9]*)*\z/', $key) !== 1
                || !is_scalar($quantity) || !$this->isDecimal(trim((string) $quantity))
            ) {
                $this->showProductFormError($business, 'Enter a valid non-negative quantity for every color and size.', (int) $productId);
                return;
            }
        }
        $colorImageUploads = [];
        if (isset($_FILES['color_images'])) {
            $uploads = $_FILES['color_images'];
            if (
                !is_array($uploads) || !is_array($uploads['name'] ?? null)
                || !is_array($uploads['tmp_name'] ?? null) || !is_array($uploads['error'] ?? null)
                || !is_array($uploads['size'] ?? null)
            ) {
                $this->showProductFormError($business, 'Choose up to 10 valid color images.', (int) $productId);
                return;
            }
            try {
                $uploadedCount = 0;
                foreach (array_keys($uploads['name']) as $valueId) {
                    if ((int) ($uploads['error'][$valueId] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        $uploadedCount++;
                    }
                    if ($uploadedCount > 10) {
                        throw new \RuntimeException('Upload no more than 10 color images at a time.');
                    }
                    $image = $this->validateProductImage([
                        'name' => $uploads['name'][$valueId] ?? '',
                        'tmp_name' => $uploads['tmp_name'][$valueId] ?? '',
                        'error' => $uploads['error'][$valueId] ?? UPLOAD_ERR_NO_FILE,
                        'size' => $uploads['size'][$valueId] ?? 0,
                    ]);
                    if ($image !== null) {
                        $colorImageUploads[(int) $valueId] = $image;
                    }
                }
            } catch (\RuntimeException $error) {
                $this->showProductFormError($business, $error->getMessage(), (int) $productId);
                return;
            }
        }

        $attributeGroups = [];
        if (is_array($attributeInput)) {
            if (count($attributeInput) > 10) {
                $this->showError($business, 'Select no more than ten base units for a product.');
                return;
            }
            foreach ($attributeInput as $attributeId => $selectedValueIds) {
                $attributeId = filter_var($attributeId, FILTER_VALIDATE_INT);
                if ($attributeId === false || $attributeId === null || !is_array($selectedValueIds)) {
                    $this->showError($business, 'Select valid base unit options.');
                    return;
                }
                $values = [];
                foreach (array_unique($selectedValueIds) as $selectedValueId) {
                    $selectedValueId = filter_var($selectedValueId, FILTER_VALIDATE_INT);
                    if ($selectedValueId === false || $selectedValueId === null) {
                        $this->showError($business, 'Select valid base unit options.');
                        return;
                    }
                    $valueQuery = $this->db->prepare(
                        'SELECT pa.name,av.value
                         FROM product_attributes pa
                         INNER JOIN attribute_values av ON av.attribute_id=pa.id
                         WHERE pa.id=:attribute_id AND av.id=:value_id AND pa.business_id=:business_id'
                    );
                    $valueQuery->execute([
                        'attribute_id' => $attributeId,
                        'value_id' => $selectedValueId,
                        'business_id' => $business['id'],
                    ]);
                    $option = $valueQuery->fetch();
                    if (!$option) {
                        $this->showError($business, 'A selected option is not available in this business.');
                        return;
                    }
                    $values[] = (string) $option['value'];
                    $attributeName = (string) $option['name'];
                }
                if ($values) {
                    $attributeGroups[] = ['name' => $attributeName, 'values' => $values];
                }
            }
        } else {
            foreach (preg_split('/\r\n|\r|\n/', trim((string) $attributeInput)) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || !str_contains($line, '=')) {
                    continue;
                }
                [$attributeName, $rawValues] = array_map('trim', explode('=', $line, 2));
                $values = array_values(array_filter(array_unique(array_map(
                    static fn (string $value): string => trim($value),
                    preg_split('/[,|]+/', $rawValues) ?: []
                ))));
                if ($attributeName === '' || count($values) === 0 || strlen($attributeName) > 100) {
                    $this->showError($business, 'Use one line per attribute: Size=S,M,L');
                    return;
                }
                $attributeGroups[] = ['name' => $attributeName, 'values' => $values];
            }
        }
        if (count($attributeGroups) === 0 || count($attributeGroups) > 10) {
            $this->showError($business, 'Define between one and ten attributes.');
            return;
        }

        $businessId = (int) $business['id'];
        $storedImagePaths = [];
        $replacedImagePaths = [];
        $this->db->beginTransaction();
        try {
            $productQuery = $this->db->prepare(
                'SELECT id,code,purchase_price,selling_price,discount_price,sku_prefix
                 FROM products WHERE id = :id AND business_id = :business_id AND deleted_at IS NULL'
            );
            $productQuery->execute(['id' => $productId, 'business_id' => $businessId]);
            $product = $productQuery->fetch();
            if (!$product) {
                throw new \RuntimeException('Product not found in this business.');
            }
            $purchasePrice = $matrixPurchasePrice !== null
                ? (string) $matrixPurchasePrice
                : (string) $product['purchase_price'];
            $sellingPrice = $matrixSellingPrice !== null
                ? (string) $matrixSellingPrice
                : (string) $product['selling_price'];
            $discountPrice = $matrixDiscountPrice !== null
                ? ((string) $matrixDiscountPrice === '' ? null : (string) $matrixDiscountPrice)
                : $product['discount_price'];
            if ($matrixPurchasePrice !== null || $matrixSellingPrice !== null || $matrixDiscountPrice !== null) {
                $this->db->prepare(
                    'UPDATE products SET purchase_price=:purchase_price,selling_price=:selling_price,
                     discount_price=:discount_price WHERE id=:id AND business_id=:business_id'
                )->execute([
                    'purchase_price' => $purchasePrice,
                    'selling_price' => $sellingPrice,
                    'discount_price' => $discountPrice,
                    'id' => $productId,
                    'business_id' => $businessId,
                ]);
                $this->db->prepare(
                    'UPDATE product_variants
                     SET purchase_price=:purchase_price,selling_price=:selling_price,discount_price=:discount_price
                     WHERE product_id=:product_id AND business_id=:business_id AND deleted_at IS NULL'
                )->execute([
                    'purchase_price' => $purchasePrice,
                    'selling_price' => $sellingPrice,
                    'discount_price' => $discountPrice,
                    'product_id' => $productId,
                    'business_id' => $businessId,
                ]);
            }

            $warehouseQuery = $this->db->prepare(
                'SELECT id FROM warehouses WHERE business_id = :business_id AND status = "active" ORDER BY id LIMIT 1'
            );
            $warehouseQuery->execute(['business_id' => $businessId]);
            $warehouseId = $warehouseQuery->fetchColumn();
            if (!$warehouseId) {
                throw new \RuntimeException('No active warehouse is configured for this business.');
            }

            $resolvedGroups = [];
            foreach ($attributeGroups as $group) {
                $attributeInsert = $this->db->prepare(
                    'INSERT INTO product_attributes (business_id, name)
                     VALUES (:business_id, :name)
                     ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
                );
                $attributeInsert->execute(['business_id' => $businessId, 'name' => $group['name']]);
                $attributeId = (int) $this->db->lastInsertId();
                $resolvedValues = [];
                foreach ($group['values'] as $value) {
                    $valueInsert = $this->db->prepare(
                        'INSERT INTO attribute_values (attribute_id, value)
                         VALUES (:attribute_id, :value)
                         ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
                    );
                    $valueInsert->execute(['attribute_id' => $attributeId, 'value' => $value]);
                    $resolvedValues[] = [
                        'attribute_id' => $attributeId,
                        'value_id' => (int) $this->db->lastInsertId(),
                        'name' => $group['name'],
                        'value' => $value,
                    ];
                }
                $resolvedGroups[] = $resolvedValues;
            }
            $colorNamesByValueId = [];
            foreach ($resolvedGroups as $groupValues) {
                if (!$groupValues || !in_array(strtolower((string) $groupValues[0]['name']), ['color', 'colour'], true)) {
                    continue;
                }
                foreach ($groupValues as $groupValue) {
                    $colorNamesByValueId[(int) $groupValue['value_id']] = (string) $groupValue['value'];
                }
            }
            foreach (array_keys($colorImageUploads) as $valueId) {
                if (!isset($colorNamesByValueId[$valueId])) {
                    throw new \InvalidArgumentException('Choose color images only for colors selected in the matrix.');
                }
            }

            $combinations = [[]];
            foreach ($resolvedGroups as $values) {
                $next = [];
                foreach ($combinations as $combination) {
                    foreach ($values as $value) {
                        $next[] = [...$combination, $value];
                    }
                }
                $combinations = $next;
            }
            if (count($combinations) > 500) {
                throw new \InvalidArgumentException('Variant combinations are limited to 500 per request.');
            }

            $existing = $this->db->prepare(
                'SELECT id,attribute_combination_json FROM product_variants
                 WHERE business_id = :business_id AND product_id = :product_id AND deleted_at IS NULL'
            );
            $existing->execute(['business_id' => $businessId, 'product_id' => $productId]);
            $existingCombinations = [];
            foreach ($existing->fetchAll() as $row) {
                $decoded = json_decode((string) $row['attribute_combination_json'], true);
                if (is_array($decoded)) {
                    ksort($decoded);
                    $existingCombinations[json_encode($decoded, JSON_UNESCAPED_UNICODE)] = (int) $row['id'];
                }
            }

            $insertVariant = $this->db->prepare(
                'INSERT INTO product_variants
                 (business_id,product_id,sku,barcode,attribute_combination_json,purchase_price,selling_price,discount_price)
                 VALUES (:business_id,:product_id,:sku,:barcode,:combination,:purchase_price,:selling_price,:discount_price)'
            );
            $insertLink = $this->db->prepare(
                'INSERT INTO product_variant_attributes
                 (business_id, variant_id, attribute_id, attribute_value_id)
                 VALUES (:business_id, :variant_id, :attribute_id, :attribute_value_id)'
            );
            $insertStock = $this->db->prepare(
                'INSERT INTO stock_levels (business_id, warehouse_id, variant_id, quantity)
                 VALUES (:business_id, :warehouse_id, :variant_id, :quantity)'
            );
            $insertMovement = $this->db->prepare(
                'INSERT INTO stock_movements
                 (business_id, warehouse_id, variant_id, movement_type, quantity_delta, balance_after, notes, created_by)
                 VALUES (:business_id, :warehouse_id, :variant_id, "stock_in", :quantity, :balance, "Variant opening stock", :created_by)'
            );
            $stockCheck = $this->db->prepare(
                'SELECT id,quantity,reserved_quantity FROM stock_levels
                 WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id FOR UPDATE'
            );
            $stockUpdate = $this->db->prepare(
                'UPDATE stock_levels SET quantity=:quantity WHERE id=:id AND business_id=:business_id'
            );
            $adjustmentMovement = $this->db->prepare(
                'INSERT INTO stock_movements
                 (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,notes,created_by)
                 VALUES (:business_id,:warehouse_id,:variant_id,"adjustment",:delta,:balance,"Color/size matrix stock adjustment",:created_by)'
            );
            $syncVariantPrice = $this->db->prepare(
                'UPDATE product_variants
                 SET purchase_price=:purchase_price,selling_price=:selling_price,discount_price=:discount_price
                 WHERE id=:id AND business_id=:business_id'
            );

            $created = 0;
            foreach ($combinations as $combination) {
                $combinationNames = [];
                $combinationDescription = [];
                $matrixValueIds = [];
                foreach ($combination as $item) {
                    $combinationNames[$item['name']] = $item['value'];
                    $combinationDescription[] = $item['value'];
                    $matrixValueIds[(int) $item['attribute_id']] = (int) $item['value_id'];
                }
                ksort($combinationNames);
                ksort($matrixValueIds, SORT_NUMERIC);
                $combinationKey = json_encode($combinationNames, JSON_UNESCAPED_UNICODE);
                $matrixKey = implode('__', array_map(
                    static fn (int $attributeId, int $valueId): string => $attributeId . '_' . $valueId,
                    array_keys($matrixValueIds),
                    array_values($matrixValueIds)
                ));
                $quantity = (string) ($stockMatrix[$matrixKey] ?? $initialStock);
                $existingVariantId = $existingCombinations[$combinationKey] ?? null;
                if ($existingVariantId !== null) {
                    $syncVariantPrice->execute([
                        'purchase_price' => $purchasePrice,
                        'selling_price' => $sellingPrice,
                        'discount_price' => $discountPrice,
                        'id' => $existingVariantId,
                        'business_id' => $businessId,
                    ]);
                    $stockCheck->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $warehouseId,
                        'variant_id' => $existingVariantId,
                    ]);
                    $stockLevel = $stockCheck->fetch();
                    if (!$stockLevel) {
                        $insertStock->execute([
                            'business_id' => $businessId,
                            'warehouse_id' => $warehouseId,
                            'variant_id' => $existingVariantId,
                            'quantity' => $quantity,
                        ]);
                        if ((float) $quantity > 0) {
                            $insertMovement->execute([
                                'business_id' => $businessId,
                                'warehouse_id' => $warehouseId,
                                'variant_id' => $existingVariantId,
                                'quantity' => $quantity,
                                'balance' => $quantity,
                                'created_by' => $userId,
                            ]);
                        }
                        continue;
                    }
                    if ((float) $quantity < (float) $stockLevel['reserved_quantity']) {
                        throw new \InvalidArgumentException('Stock cannot be reduced below quantities already reserved for orders.');
                    }
                    $delta = (float) $quantity - (float) $stockLevel['quantity'];
                    if (abs($delta) > 0.0000001) {
                        $stockUpdate->execute([
                            'quantity' => $quantity,
                            'id' => $stockLevel['id'],
                            'business_id' => $businessId,
                        ]);
                        $adjustmentMovement->execute([
                            'business_id' => $businessId,
                            'warehouse_id' => $warehouseId,
                            'variant_id' => $existingVariantId,
                            'delta' => $delta,
                            'balance' => $quantity,
                            'created_by' => $userId,
                        ]);
                    }
                    continue;
                }

                $prefix = $skuPrefix !== '' ? $skuPrefix : ($product['sku_prefix'] ?: ($product['code'] ?: 'VAR'));
                $baseSku = strtoupper(preg_replace('/[^A-Za-z0-9-]+/', '-', $prefix . '-' . implode('-', $combinationDescription)));
                $baseSku = trim($baseSku, '-');
                $candidateSku = substr($baseSku, 0, 90);
                $suffix = 2;
                while (true) {
                    $skuCheck = $this->db->prepare(
                        'SELECT 1 FROM product_variants WHERE business_id = :business_id AND sku = :sku'
                    );
                    $skuCheck->execute(['business_id' => $businessId, 'sku' => $candidateSku]);
                    if (!$skuCheck->fetchColumn()) {
                        break;
                    }
                    $candidateSku = substr($baseSku, 0, 87) . '-' . $suffix++;
                }

                $insertVariant->execute([
                    'business_id' => $businessId,
                    'product_id' => $productId,
                    'sku' => $candidateSku,
                    'barcode' => null,
                    'combination' => $combinationKey,
                    'purchase_price' => $purchasePrice,
                    'selling_price' => $sellingPrice,
                    'discount_price' => $discountPrice,
                ]);
                $variantId = (int) $this->db->lastInsertId();
                foreach ($combination as $item) {
                    $insertLink->execute([
                        'business_id' => $businessId,
                        'variant_id' => $variantId,
                        'attribute_id' => $item['attribute_id'],
                        'attribute_value_id' => $item['value_id'],
                    ]);
                }
                $insertStock->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $warehouseId,
                    'variant_id' => $variantId,
                    'quantity' => $quantity,
                ]);
                if ((float) $quantity > 0) {
                    $insertMovement->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $warehouseId,
                        'variant_id' => $variantId,
                        'quantity' => $quantity,
                        'balance' => $quantity,
                        'created_by' => $userId,
                    ]);
                }
                $existingCombinations[$combinationKey] = $variantId;
                $created++;
            }
            if ($colorImageUploads) {
                $sortQuery = $this->db->prepare(
                    'SELECT COALESCE(MAX(sort_order),-1)+1 FROM product_images
                     WHERE business_id=:business_id AND product_id=:product_id'
                );
                $sortQuery->execute(['business_id' => $businessId, 'product_id' => $productId]);
                $sortOrder = (int) $sortQuery->fetchColumn();
                $existingImageQuery = $this->db->prepare(
                    'SELECT id,file_path FROM product_images
                     WHERE business_id=:business_id AND product_id=:product_id
                       AND color_name=:color_name AND size_name IS NULL
                     ORDER BY sort_order,id LIMIT 1 FOR UPDATE'
                );
                $replaceImage = $this->db->prepare(
                    'UPDATE product_images SET file_path=:file_path
                     WHERE id=:id AND business_id=:business_id AND product_id=:product_id'
                );
                $insertImage = $this->db->prepare(
                    'INSERT INTO product_images (business_id,product_id,color_name,size_name,file_path,sort_order)
                     VALUES (:business_id,:product_id,:color_name,NULL,:file_path,:sort_order)'
                );
                foreach ($colorImageUploads as $valueId => $imageUpload) {
                    $storedImagePath = $this->storeProductImage($imageUpload);
                    $storedImagePaths[] = $storedImagePath;
                    $colorName = $colorNamesByValueId[$valueId];
                    $existingImageQuery->execute([
                        'business_id' => $businessId,
                        'product_id' => $productId,
                        'color_name' => $colorName,
                    ]);
                    $existingImage = $existingImageQuery->fetch();
                    if ($existingImage) {
                        $replaceImage->execute([
                            'file_path' => $storedImagePath,
                            'id' => $existingImage['id'],
                            'business_id' => $businessId,
                            'product_id' => $productId,
                        ]);
                        $replacedImagePaths[] = (string) $existingImage['file_path'];
                    } else {
                        $insertImage->execute([
                            'business_id' => $businessId,
                            'product_id' => $productId,
                            'color_name' => $colorName,
                            'file_path' => $storedImagePath,
                            'sort_order' => $sortOrder++,
                        ]);
                    }
                }
            }
            $this->db->commit();
            foreach ($replacedImagePaths as $replacedImagePath) {
                $this->removeProductImage($replacedImagePath);
            }
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($error instanceof \InvalidArgumentException) {
                $this->showProductFormError($business, $error->getMessage(), (int) $productId);
                return;
            }
            throw $error;
        }

        \App\Helpers\Response::redirect(Url::to('/products/edit?id=' . (int) $productId));
    }

    public function updateAttribute(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.update');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/base-units'));
        }
        $attributeId = filter_var($_POST['attribute_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['attribute_name'] ?? ''));
        $values = preg_split('/[,\r\n]+/', (string) ($_POST['attribute_values'] ?? '')) ?: [];
        $values = array_values(array_filter(array_unique(array_map(
            static fn (string $value): string => trim($value),
            $values
        ))));
        if (
            $attributeId === false || $attributeId === null || $attributeId <= 0
            || $name === '' || strlen($name) > 100 || count($values) === 0
            || count($values) > 100 || count(array_filter($values, static fn (string $value): bool => strlen($value) > 100)) > 0
        ) {
            $this->showBaseUnitError($business, 'Use a unit name and up to 100 values, each 100 characters or fewer.');
            return;
        }

        $this->db->beginTransaction();
        try {
            $current = $this->db->prepare(
                'SELECT name FROM product_attributes
                 WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $current->execute(['id' => $attributeId, 'business_id' => (int) $business['id']]);
            $currentName = $current->fetchColumn();
            if (!is_string($currentName)) {
                throw new \RuntimeException('Base unit not found in this business.');
            }
            $update = $this->db->prepare(
                'UPDATE product_attributes SET name=:name
                 WHERE id=:id AND business_id=:business_id'
            );
            $update->execute(['name' => $name, 'id' => $attributeId, 'business_id' => (int) $business['id']]);
            if ($currentName !== $name) {
                $variants = $this->db->prepare(
                    'SELECT pv.id,pv.attribute_combination_json
                     FROM product_variants pv
                     INNER JOIN product_variant_attributes pva ON pva.variant_id=pv.id
                     WHERE pva.attribute_id=:attribute_id AND pv.business_id=:business_id'
                );
                $variants->execute(['attribute_id' => $attributeId, 'business_id' => (int) $business['id']]);
                $variantUpdate = $this->db->prepare(
                    'UPDATE product_variants SET attribute_combination_json=:combination
                     WHERE id=:id AND business_id=:business_id'
                );
                foreach ($variants->fetchAll() as $variant) {
                    $combination = json_decode((string) $variant['attribute_combination_json'], true);
                    if (is_array($combination) && array_key_exists($currentName, $combination)) {
                        $combination[$name] = $combination[$currentName];
                        unset($combination[$currentName]);
                        ksort($combination);
                        $variantUpdate->execute([
                            'combination' => json_encode($combination, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'id' => $variant['id'],
                            'business_id' => (int) $business['id'],
                        ]);
                    }
                }
            }
            $existing = $this->db->prepare('SELECT id,value FROM attribute_values WHERE attribute_id=:attribute_id');
            $existing->execute(['attribute_id' => $attributeId]);
            $existingRows = $existing->fetchAll();
            $existingValues = [];
            $desiredValues = [];
            foreach ($values as $value) {
                $desiredValues[strtolower($value)] = $value;
            }
            $valueUsage = $this->db->prepare(
                'SELECT 1 FROM product_variant_attributes
                 WHERE attribute_value_id=:value_id LIMIT 1'
            );
            $deleteValue = $this->db->prepare('DELETE FROM attribute_values WHERE id=:id AND attribute_id=:attribute_id');
            foreach ($existingRows as $row) {
                $key = strtolower($row['value']);
                $existingValues[$key] = (int) $row['id'];
                if (!isset($desiredValues[$key])) {
                    $valueUsage->execute(['value_id' => $row['id']]);
                    if (!$valueUsage->fetchColumn()) {
                        $deleteValue->execute(['id' => $row['id'], 'attribute_id' => $attributeId]);
                        unset($existingValues[$key]);
                    }
                }
            }
            $insert = $this->db->prepare(
                'INSERT INTO attribute_values (attribute_id,value) VALUES (:attribute_id,:value)'
            );
            foreach ($values as $value) {
                if (!isset($existingValues[strtolower($value)])) {
                    $insert->execute(['attribute_id' => $attributeId, 'value' => $value]);
                }
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/base-units'));
    }

    public function deleteAttribute(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.delete');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/base-units'));
        }
        $attributeId = filter_var($_POST['attribute_id'] ?? null, FILTER_VALIDATE_INT);
        if ($attributeId !== false) {
            $delete = $this->db->prepare(
                'DELETE pa FROM product_attributes pa
                 WHERE pa.id=:id AND pa.business_id=:business_id
                   AND NOT EXISTS (
                     SELECT 1 FROM product_variant_attributes pva
                     WHERE pva.attribute_id=pa.id
                   )'
            );
            $delete->execute(['id' => $attributeId, 'business_id' => (int) $business['id']]);
        }
        Response::redirect(Url::to('/base-units'));
    }

    public function updateVariant(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'products.update');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/products'));
        }
        $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $barcode = trim((string) ($_POST['barcode'] ?? ''));
        $stock = trim((string) ($_POST['stock_quantity'] ?? ''));
        $warehouseId = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? 'active');
        if (
            $variantId === false || $sku === '' || strlen($sku) > 100
            || !$this->isDecimal($stock) || $warehouseId === false || $warehouseId <= 0
            || !in_array($status, ['active','inactive','archived'], true)
        ) {
            Response::redirect(Url::to('/products'));
        }

        $this->db->beginTransaction();
        try {
            $variantCheck = $this->db->prepare(
                'SELECT pv.id,pv.product_id,sl.id AS stock_id,sl.warehouse_id,sl.quantity,
                        COALESCE(sl.reserved_quantity,0) AS reserved_quantity
                 FROM product_variants pv
                 INNER JOIN stock_levels sl ON sl.variant_id=pv.id AND sl.business_id=pv.business_id
                 WHERE pv.id=:id AND pv.business_id=:business_id AND sl.warehouse_id=:warehouse_id FOR UPDATE'
            );
            $variantCheck->execute([
                'id' => $variantId,
                'business_id' => (int) $business['id'],
                'warehouse_id' => $warehouseId,
            ]);
            $variant = $variantCheck->fetch();
            if (!$variant) {
                throw new \RuntimeException('Variant not found.');
            }
            if ((float) $stock < (float) $variant['reserved_quantity']) {
                throw new \RuntimeException('Stock cannot be reduced below the quantity already reserved for orders.');
            }
            $update = $this->db->prepare(
                'UPDATE product_variants
                 SET sku=:sku,barcode=:barcode,status=:status
                 WHERE id=:id AND business_id=:business_id'
            );
            $update->execute([
                'sku' => $sku,
                'barcode' => $barcode === '' ? null : $barcode,
                'status' => $status,
                'id' => $variantId,
                'business_id' => (int) $business['id'],
            ]);

            if ($variant['stock_id']) {
                $delta = (float) $stock - (float) $variant['quantity'];
                $stockUpdate = $this->db->prepare(
                    'UPDATE stock_levels SET quantity=:quantity
                     WHERE id=:id AND business_id=:business_id'
                );
                $stockUpdate->execute([
                    'quantity' => $stock,
                    'id' => $variant['stock_id'],
                    'business_id' => (int) $business['id'],
                ]);
                if (abs($delta) > 0.0000001) {
                    $movement = $this->db->prepare(
                        'INSERT INTO stock_movements
                         (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,notes,created_by)
                         VALUES (:business_id,:warehouse_id,:variant_id,"adjustment",:delta,:balance,"Manual variant stock adjustment",:created_by)'
                    );
                    $movement->execute([
                        'business_id' => (int) $business['id'],
                        'warehouse_id' => $variant['warehouse_id'],
                        'variant_id' => $variantId,
                        'delta' => $delta,
                        'balance' => $stock,
                        'created_by' => $userId,
                    ]);
                }
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($error instanceof \RuntimeException) {
                $this->showError($business, $error->getMessage());
                return;
            }
            if ($error instanceof \PDOException && $error->getCode() === '23000') {
                Response::redirect(Url::to('/products/edit?id=' . (int) $variant['product_id']));
            }
            throw $error;
        }
        Response::redirect(Url::to('/products/edit?id=' . (int) $variant['product_id']));
    }

    private function showError(array $business, string $error): void
    {
        $this->render('products/index', [
            'business' => $business,
            'products' => $this->fetchProducts($business),
            ...$this->loadProductClassifications((int) $business['id']),
            'search' => '',
            'error' => $error,
            'taxonomyError' => '',
            'taxonomySuccess' => '',
        ]);
    }

    private function showProductFormError(array $business, string $error, ?int $productId): void
    {
        $formValues = [];
        foreach ([
            'name', 'code', 'website_url', 'description', 'purchase_price', 'selling_price',
            'discount_price', 'unit', 'weight', 'status', 'sku', 'opening_stock', 'category_id', 'brand_id',
        ] as $field) {
            if (isset($_POST[$field]) && is_scalar($_POST[$field])) {
                $formValues[$field] = (string) $_POST[$field];
            }
        }
        foreach ([
            'matrix_purchase_price' => 'purchase_price',
            'matrix_selling_price' => 'selling_price',
            'matrix_discount_price' => 'discount_price',
        ] as $postedField => $productField) {
            if (isset($_POST[$postedField]) && is_scalar($_POST[$postedField])) {
                $formValues[$productField] = (string) $_POST[$postedField];
            }
        }

        $product = null;
        $images = [];
        $variants = [];
        $baseUnits = $this->loadBaseUnits((int) $business['id']);
        $matrixData = [
            'primaryWarehouseId' => 0,
            'primaryWarehouseName' => '',
            'matrixStocks' => [],
            'selectedColorValueIds' => [],
            'selectedSizeValueIds' => [],
        ];
        if ($productId !== null) {
            $productQuery = $this->db->prepare(
                'SELECT * FROM products
                 WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL'
            );
            $productQuery->execute(['id' => $productId, 'business_id' => $business['id']]);
            $product = $productQuery->fetch() ?: null;
            if ($product === null) {
                $this->showError($business, $error);
                return;
            }
            $imageQuery = $this->db->prepare(
                'SELECT id,file_path,color_name,size_name,sort_order
                 FROM product_images
                 WHERE product_id=:product_id AND business_id=:business_id
                 ORDER BY sort_order,id'
            );
            $imageQuery->execute(['product_id' => $productId, 'business_id' => $business['id']]);
            $images = $imageQuery->fetchAll();
            $variantQuery = $this->db->prepare(
                'SELECT pv.id,pv.sku,pv.barcode,pv.attribute_combination_json,pv.purchase_price,pv.selling_price,pv.status,
                        w.id AS warehouse_id,w.name AS warehouse_name,
                        sl.quantity,sl.reserved_quantity,sl.quantity-sl.reserved_quantity AS available_quantity
                 FROM product_variants pv
                 LEFT JOIN stock_levels sl ON sl.variant_id=pv.id AND sl.business_id=pv.business_id
                 LEFT JOIN warehouses w ON w.id=sl.warehouse_id AND w.business_id=sl.business_id
                 WHERE pv.business_id=:business_id AND pv.product_id=:product_id AND pv.deleted_at IS NULL
                 ORDER BY pv.sku,w.name'
            );
            $variantQuery->execute(['business_id' => $business['id'], 'product_id' => $productId]);
            $variants = $variantQuery->fetchAll();
            $warehouseQuery = $this->db->prepare(
                'SELECT id,name FROM warehouses WHERE business_id=:business_id AND status="active" ORDER BY id LIMIT 1'
            );
            $warehouseQuery->execute(['business_id' => $business['id']]);
            $primaryWarehouse = $warehouseQuery->fetch() ?: [];
            $matrixData = $this->loadVariantMatrixData(
                (int) $business['id'],
                $productId,
                $baseUnits,
                (int) ($primaryWarehouse['id'] ?? 0)
            );
            $matrixData['primaryWarehouseName'] = (string) ($primaryWarehouse['name'] ?? '');
            $colorUnit = null;
            $sizeUnit = null;
            foreach ($baseUnits as $baseUnit) {
                $unitName = strtolower((string) $baseUnit['name']);
                if (in_array($unitName, ['color', 'colour'], true)) {
                    $colorUnit = $baseUnit;
                } elseif ($unitName === 'size') {
                    $sizeUnit = $baseUnit;
                }
            }
            $submittedAttributes = $_POST['attributes'] ?? [];
            if (is_array($submittedAttributes)) {
                foreach ([
                    'color' => $colorUnit,
                    'size' => $sizeUnit,
                ] as $dimension => $unit) {
                    if (!$unit || !is_array($submittedAttributes[$unit['id']] ?? null)) {
                        continue;
                    }
                    $validIds = array_column($unit['values'], 'id');
                    $selectedIds = array_values(array_filter(
                        array_map('intval', $submittedAttributes[$unit['id']]),
                        static fn (int $valueId): bool => in_array($valueId, $validIds, true)
                    ));
                    $matrixData[$dimension === 'color' ? 'selectedColorValueIds' : 'selectedSizeValueIds'] =
                        array_values(array_unique(array_merge(
                            $matrixData[$dimension === 'color' ? 'selectedColorValueIds' : 'selectedSizeValueIds'],
                            $selectedIds
                        )));
                }
            }
            $submittedMatrix = $_POST['stock_matrix'] ?? [];
            if (is_array($submittedMatrix)) {
                foreach ($submittedMatrix as $key => $quantity) {
                    if (
                        is_string($key) && is_scalar($quantity)
                        && preg_match('/\A[1-9][0-9]*_[1-9][0-9]*(?:__[1-9][0-9]*_[1-9][0-9]*)*\z/', $key) === 1
                        && $this->isDecimal(trim((string) $quantity))
                    ) {
                        $matrixData['matrixStocks'][$key] = (float) $quantity;
                    }
                }
            }
        }

        $this->render('products/form', [
            'business' => $business,
            'product' => $product,
            'isEdit' => $productId !== null,
            'formValues' => $formValues,
            'images' => $images,
            'variants' => $variants,
            'baseUnits' => $baseUnits,
            ...$this->loadProductClassifications((int) $business['id']),
            ...$matrixData,
            'error' => $error,
        ]);
    }

    private function showBaseUnitError(array $business, string $error): void
    {
        $this->render('products/base-units', [
            'business' => $business,
            'baseUnits' => $this->loadBaseUnits((int) $business['id']),
            ...$this->loadProductClassifications((int) $business['id']),
            'error' => $error,
        ]);
    }

    private function loadBaseUnits(int $businessId): array
    {
        $query = $this->db->prepare(
            'SELECT pa.id,pa.name,av.id AS value_id,av.value
             FROM product_attributes pa
             LEFT JOIN attribute_values av ON av.attribute_id=pa.id
             WHERE pa.business_id=:business_id
             ORDER BY pa.sort_order,pa.name,av.sort_order,av.value'
        );
        $query->execute(['business_id' => $businessId]);
        $baseUnits = [];
        foreach ($query->fetchAll() as $row) {
            $attributeId = (int) $row['id'];
            if (!isset($baseUnits[$attributeId])) {
                $baseUnits[$attributeId] = ['id' => $attributeId, 'name' => $row['name'], 'values' => []];
            }
            if ($row['value_id'] !== null) {
                $baseUnits[$attributeId]['values'][] = [
                    'id' => (int) $row['value_id'],
                    'value' => $row['value'],
                ];
            }
        }
        return array_values($baseUnits);
    }

    private function loadVariantMatrixData(
        int $businessId,
        int $productId,
        array $baseUnits,
        int $warehouseId
    ): array {
        $colorUnit = null;
        $sizeUnit = null;
        foreach ($baseUnits as $baseUnit) {
            $unitName = strtolower((string) $baseUnit['name']);
            if (in_array($unitName, ['color', 'colour'], true)) {
                $colorUnit = $baseUnit;
            } elseif ($unitName === 'size') {
                $sizeUnit = $baseUnit;
            }
        }

        $matrixStocks = [];
        $selectedColorValueIds = [];
        $selectedSizeValueIds = [];
        if ($colorUnit && $sizeUnit && $warehouseId > 0) {
            $matrixStockQuery = $this->db->prepare(
                'SELECT color_link.attribute_value_id AS color_value_id,
                        size_link.attribute_value_id AS size_value_id,COALESCE(sl.quantity,0) AS quantity
                 FROM product_variants pv
                 INNER JOIN product_variant_attributes color_link
                   ON color_link.variant_id=pv.id AND color_link.business_id=pv.business_id
                  AND color_link.attribute_id=:color_attribute_id
                 INNER JOIN product_variant_attributes size_link
                   ON size_link.variant_id=pv.id AND size_link.business_id=pv.business_id
                  AND size_link.attribute_id=:size_attribute_id
                 LEFT JOIN stock_levels sl
                   ON sl.variant_id=pv.id AND sl.business_id=pv.business_id AND sl.warehouse_id=:warehouse_id
                 WHERE pv.business_id=:business_id AND pv.product_id=:product_id AND pv.deleted_at IS NULL
                   AND (SELECT COUNT(*) FROM product_variant_attributes all_links
                        WHERE all_links.variant_id=pv.id AND all_links.business_id=pv.business_id)=2'
            );
            $matrixStockQuery->execute([
                'color_attribute_id' => $colorUnit['id'],
                'size_attribute_id' => $sizeUnit['id'],
                'warehouse_id' => $warehouseId,
                'business_id' => $businessId,
                'product_id' => $productId,
            ]);
            foreach ($matrixStockQuery->fetchAll() as $matrixStock) {
                $colorValueId = (int) $matrixStock['color_value_id'];
                $sizeValueId = (int) $matrixStock['size_value_id'];
                $selectedColorValueIds[] = $colorValueId;
                $selectedSizeValueIds[] = $sizeValueId;
                $matrixValueIds = [
                    (int) $colorUnit['id'] => $colorValueId,
                    (int) $sizeUnit['id'] => $sizeValueId,
                ];
                ksort($matrixValueIds, SORT_NUMERIC);
                $matrixKey = implode('__', array_map(
                    static fn (int $attributeId, int $valueId): string => $attributeId . '_' . $valueId,
                    array_keys($matrixValueIds),
                    array_values($matrixValueIds)
                ));
                $matrixStocks[$matrixKey] = (float) $matrixStock['quantity'];
            }
        }

        return [
            'primaryWarehouseId' => $warehouseId,
            'matrixStocks' => $matrixStocks,
            'selectedColorValueIds' => array_values(array_unique($selectedColorValueIds)),
            'selectedSizeValueIds' => array_values(array_unique($selectedSizeValueIds)),
        ];
    }

    private function resolveImageDimensions(int $businessId, mixed $colorValueId, mixed $sizeValueId): array
    {
        $resolve = function (mixed $valueId, array $attributeNames, string $label) use ($businessId): string {
            if ($valueId === '' || $valueId === null) {
                return '';
            }
            $valueId = filter_var($valueId, FILTER_VALIDATE_INT);
            if ($valueId === false || $valueId === null || $valueId <= 0) {
                throw new \RuntimeException('Choose a valid ' . $label . ' base unit value.');
            }
            $query = $this->db->prepare(
                'SELECT av.value
                 FROM attribute_values av
                 INNER JOIN product_attributes pa ON pa.id=av.attribute_id
                 WHERE av.id=:value_id AND pa.business_id=:business_id AND LOWER(pa.name) IN (:name_one,:name_two)'
            );
            $query->execute([
                'value_id' => $valueId,
                'business_id' => $businessId,
                'name_one' => $attributeNames[0],
                'name_two' => $attributeNames[1],
            ]);
            $value = $query->fetchColumn();
            if (!is_string($value)) {
                throw new \RuntimeException('Choose a valid ' . $label . ' value from Base units.');
            }
            return $value;
        };
        return [
            $resolve($colorValueId, ['color', 'colour'], 'color'),
            $resolve($sizeValueId, ['size', 'size'], 'size'),
        ];
    }

    private function normalizeWebsiteUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        if (
            !is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            throw new \RuntimeException('Enter a valid website URL beginning with http:// or https://.');
        }
        return $url;
    }

    private function addProductColor(array &$colors, mixed $color): void
    {
        if (!is_string($color) || trim($color) === '') {
            return;
        }
        $color = trim($color);
        foreach ($colors as $existingColor) {
            if (strcasecmp($existingColor, $color) === 0) {
                return;
            }
        }
        $colors[] = $color;
    }

    private function colorFromCombination(mixed $combinationJson): ?string
    {
        $combination = json_decode((string) $combinationJson, true);
        if (!is_array($combination)) {
            return null;
        }
        foreach ($combination as $name => $value) {
            if (in_array(strtolower(trim((string) $name)), ['color', 'colour'], true) && is_string($value)) {
                return trim($value) === '' ? null : trim($value);
            }
        }
        return null;
    }

    private function sizeFromCombination(mixed $combinationJson): ?string
    {
        $combination = json_decode((string) $combinationJson, true);
        if (!is_array($combination)) {
            return null;
        }
        foreach ($combination as $name => $value) {
            if (strtolower(trim((string) $name)) === 'size' && is_string($value)) {
                return trim($value) === '' ? null : trim($value);
            }
        }
        return null;
    }

    private function validateProductImages(mixed $uploads): array
    {
        if ($uploads === null) {
            return [];
        }
        if (
            !is_array($uploads)
            || !is_array($uploads['name'] ?? null)
            || !is_array($uploads['tmp_name'] ?? null)
            || !is_array($uploads['error'] ?? null)
            || !is_array($uploads['size'] ?? null)
        ) {
            throw new \RuntimeException('Choose valid product images.');
        }
        if (count($uploads['name']) > 10) {
            throw new \RuntimeException('Upload no more than 10 product images at a time.');
        }

        $validUploads = [];
        foreach (array_keys($uploads['name']) as $index) {
            $upload = [
                'name' => $uploads['name'][$index] ?? '',
                'tmp_name' => $uploads['tmp_name'][$index] ?? '',
                'error' => $uploads['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $uploads['size'][$index] ?? 0,
            ];
            $validated = $this->validateProductImage($upload);
            if ($validated !== null) {
                $validUploads[] = $validated;
            }
        }
        return $validUploads;
    }

    private function validateProductImage(mixed $upload): ?array
    {
        if ($upload === null) {
            return null;
        }
        if (!is_array($upload)) {
            throw new \RuntimeException('Choose a valid product image.');
        }

        $uploadError = filter_var($upload['error'] ?? UPLOAD_ERR_NO_FILE, FILTER_VALIDATE_INT);
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($uploadError !== UPLOAD_ERR_OK) {
            $message = match ($uploadError) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Product image must be 5 MB or smaller.',
                UPLOAD_ERR_PARTIAL => 'The product image upload was incomplete. Please try again.',
                UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary directory is unavailable.',
                UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded product image.',
                default => 'The product image could not be uploaded. Please try again.',
            };
            throw new \RuntimeException($message);
        }

        $temporaryPath = $upload['tmp_name'] ?? null;
        if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
            throw new \RuntimeException('Choose a valid product image.');
        }
        $size = filesize($temporaryPath);
        if ($size === false || $size <= 0 || $size > self::MAX_PRODUCT_IMAGE_BYTES) {
            throw new \RuntimeException('Product image must be greater than 0 bytes and no larger than 5 MB.');
        }

        $imageInfo = @getimagesize($temporaryPath);
        $fileInfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($temporaryPath);
        $allowedTypes = [
            'image/jpeg' => ['extension' => 'jpg', 'type' => IMAGETYPE_JPEG],
            'image/png' => ['extension' => 'png', 'type' => IMAGETYPE_PNG],
            'image/webp' => ['extension' => 'webp', 'type' => IMAGETYPE_WEBP],
        ];
        if (
            $imageInfo === false || !is_string($mimeType) || !isset($allowedTypes[$mimeType])
            || ($imageInfo[2] ?? null) !== $allowedTypes[$mimeType]['type']
            || ($imageInfo[0] ?? 0) < 1 || ($imageInfo[1] ?? 0) < 1
            || $imageInfo[0] > 8000 || $imageInfo[1] > 8000
            || $imageInfo[0] * $imageInfo[1] > 25000000
        ) {
            throw new \RuntimeException('Use a valid JPEG, PNG, or WebP product image up to 8,000 pixels per side.');
        }

        return [
            'temporary_path' => $temporaryPath,
            'extension' => $allowedTypes[$mimeType]['extension'],
        ];
    }

    private function storeProductImage(array $imageUpload): string
    {
        $directory = $this->basePath . '/public/uploads/products';
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('The product image directory could not be created.');
        }
        if (!is_writable($directory)) {
            throw new \RuntimeException('The product image directory is not writable by the server.');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $imageUpload['extension'];
        $destination = $directory . '/' . $fileName;
        if (!move_uploaded_file($imageUpload['temporary_path'], $destination)) {
            throw new \RuntimeException('The server could not save the uploaded product image.');
        }

        return 'uploads/products/' . $fileName;
    }

    private function removeProductImage(string $relativePath): void
    {
        $imagePath = $this->basePath . '/public/' . $relativePath;
        if (is_file($imagePath) && !unlink($imagePath)) {
            error_log('Unable to remove a product image after its database transaction failed.');
        }
    }

    private function isDecimal(string $value): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,4})?$/', $value) === 1;
    }
}
