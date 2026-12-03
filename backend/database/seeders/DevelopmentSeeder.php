<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Reason;
use App\Models\Role;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class DevelopmentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('DevelopmentSeeder is restricted to local or isolated testing environments.');
        }
        if (app()->environment('testing')) {
            app(TestDatabaseGuard::class)->assertSafe();
        }
        $password = config('crm.development_password');
        if (! is_string($password) || strlen($password) < 12) {
            throw new LogicException('Set CRM_DEVELOPMENT_PASSWORD with at least 12 characters before seeding development accounts.');
        }
        DB::transaction(function () use ($password): void {
            $this->call(PermissionSeeder::class);
            $sites = collect(range(1, 4))->map(fn (int $number) => Site::query()->firstOrCreate(['code' => 'D0'.$number], ['name' => 'Điểm '.$number, 'is_active' => true, 'opening_status' => 'NOT_READY', 'version' => 1]));
            $manager = User::query()->firstOrCreate(['email' => 'manager@marketcrm.test'], ['name' => 'Quản lý', 'username' => 'manager', 'password' => $password]);
            $manager->roles()->sync([Role::query()->where('code', 'manager')->sole()->id]);
            $manager->sites()->sync($sites->pluck('id'));
            foreach ($sites as $index => $site) {
                foreach (['leader' => 'Trưởng điểm', 'staff' => 'Nhân viên'] as $code => $label) {
                    $user = User::query()->firstOrCreate(['email' => $code.'.'.($index + 1).'@marketcrm.test'], ['name' => $label.' '.($index + 1), 'username' => $code.'.'.($index + 1), 'password' => $password]);
                    $user->roles()->sync([Role::query()->where('code', $code)->sole()->id]);
                    $user->sites()->sync([$site->id]);
                }
            }
            // Reference data only: opening stock is posted by its action in B04.
            foreach ([['code' => 'DEMO_CA_CHUA', 'name' => 'Cà chua (dữ liệu thử)'], ['code' => 'DEMO_CAI_XANH', 'name' => 'Cải xanh (dữ liệu thử)']] as $product) {
                Product::query()->firstOrCreate(['code' => $product['code']], ['name' => $product['name'], 'category' => 'Rau củ', 'unit' => 'kg', 'is_active' => true, 'version' => 1]);
            }
            Supplier::query()->firstOrCreate(['code' => 'DEMO_NCC'], ['name' => 'Nhà cung cấp thử', 'phone' => '0900000001', 'notes' => 'Dữ liệu mẫu để kiểm tra CRM.', 'is_active' => true, 'version' => 1]);
            Customer::query()->firstOrCreate(['code' => 'DEMO_KHACH'], ['name' => 'Khách hàng thử', 'phone' => '0900000002', 'phone_normalized' => '0900000002', 'type' => 'WHOLESALE', 'notes' => 'Dữ liệu mẫu để kiểm tra CRM.', 'is_active' => true, 'version' => 1]);
            foreach (['WASTE' => ['DEMO_HU_HONG', 'Hư hỏng (dữ liệu thử)'], 'ADJUSTMENT' => ['DEMO_DIEU_CHINH', 'Điều chỉnh (dữ liệu thử)']] as $type => [$code, $name]) {
                Reason::query()->firstOrCreate(['code' => $code], ['name' => $name, 'type' => $type, 'is_active' => true, 'version' => 1]);
            }
        });
    }
}
