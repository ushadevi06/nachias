@php
$user = auth()->user();
$isSuper = $user->id == 1;
@endphp
<div class="layout-wrapper layout-navbar-full layout-horizontal layout-without-menu">
    <div class="layout-container">
        <!-- Layout container -->
        <nav class="layout-navbar navbar navbar-expand-xl align-items-center" id="layout-navbar">
            <div class="container-xxl">
                <div class="navbar-brand app-brand demo d-none d-xl-flex py-0 me-6">
                    <a href="{{ url('dashboard') }}" class="app-brand-link gap-2">
                        <span class="app-brand-text demo menu-text text-primary fw-bold ms-1">Nachias</span>
                    </a>
                    <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-xl-none">
                        <i class="icon-base ri ri-close-line icon-sm"></i>
                    </a>
                </div>
                <div class="layout-menu-toggle navbar-nav align-items-xl-center me-4 me-xl-0  d-xl-none  ">
                    <a class="nav-item nav-link px-0 me-xl-6" href="javascript:void(0)">
                        <i class="icon-base ri ri-menu-line icon-md"></i>
                    </a>
                </div>
                <div class="navbar-nav-right d-flex align-items-center justify-content-end" id="navbar-collapse">
                    <ul class="navbar-nav flex-row align-items-center ms-md-auto">
                        <!-- User -->
                        <li
                            class="nav-item navbar-dropdown dropdown-user dropdown d-flex align-items-center gap-2 text-black">
                            <a class="nav-link dropdown-toggle hide-arrow p-0" href="javascript:void(0);"
                                data-bs-toggle="dropdown">
                                <div class="avatar avatar-online" style="width: 38px; height: 38px; position: relative;">
                                    @php
                                        $user = auth()->user();
                                        $profileImagePath = $user->profile_image
                                            ? public_path('uploads/employee/' . $user->id . '/' . $user->profile_image)
                                            : null;
                                        $profileImageUrl = ($user->profile_image && file_exists($profileImagePath))
                                            ? url('uploads/employee/' . $user->id . '/' . $user->profile_image)
                                            : url('assets/images/user.jpg');
                                    @endphp
                                    <img src="{{ $profileImageUrl }}" alt="avatar" class="rounded-circle" style="width: 38px; height: 38px; object-fit: cover; border-radius: 50%;">
                                </div>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end mt-3 py-2">
                                <li>
                                    <a class="dropdown-item" href="javascript:void(0);">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0 me-2">
                                                <div class="avatar avatar-online" style="width: 40px; height: 40px; position: relative;">
                                                    <img src="{{ $profileImageUrl }}" alt="avatar"
                                                        class="rounded-circle" style="width: 40px; height: 40px; object-fit: cover; border-radius: 50%;">
                                                </div>
                                            </div>
                                            <div class="flex-grow-1">
                                                <h6 class="mb-0 small">{{ auth()->user()->name }}</h6>
                                                <small
                                                    class="text-body-secondary">{{ auth()->user()->getRoleNames()->first() ?? 'Administrator' }}</small>
                                            </div>
                                        </div>
                                    </a>
                                </li>
                                <li>
                                    <div class="dropdown-divider"></div>
                                </li>
                                <li>
                                    <a class="dropdown-item waves-effect" href="{{ url('profile') }}">
                                        <i class="icon-base ri ri-user-3-line icon-22px me-2"></i>
                                        <span class="align-middle">My Profile</span>
                                    </a>
                                </li>
                                <li>
                                    <div class="d-grid px-4 pt-2 pb-1">
                                        <a class="btn btn-primary d-flex waves-effect waves-light"
                                            href="{{ url('logout') }}">
                                            <small class="align-middle">Logout</small>
                                            <i class="icon-base ri ri-logout-box-r-line ms-2 icon-16px"></i>
                                        </a>
                                    </div>
                                </li>
                            </ul>
                        </li>
                        <!--/ User -->
                    </ul>
                </div>
            </div>
        </nav>
        <div class="layout-page">
            <!-- Content wrapper -->
            <div class="content-wrapper">
                <!-- Menu -->
                <aside id="layout-menu" class="layout-menu-horizontal menu-horizontal menu flex-grow-0"
                    style="touch-action: none; user-select: none; -webkit-user-drag: none; -webkit-tap-highlight-color: rgba(0, 0, 0, 0);">
                    <div class="container-xxl d-flex h-100">
                        <a href="#" class="menu-horizontal-prev disabled"></a>
                        <div class="menu-horizontal-wrapper">
                            <ul class="menu-inner" style="margin-left: 0px;">
                                <!-- Dashboards -->
                                <li class="menu-item {{ request()->is('dashboard') ? 'active' : '' }}">
                                    <a href="{{ url('dashboard') }}" class="menu-link">
                                        <i class="menu-icon icon-base ri ri-home-smile-line"></i>
                                        <div>Dashboard</div>
                                    </a>
                                </li>

                                <!-- AI Assistant -->
                                {{-- <li class="menu-item {{ request()->is('chatbot*') ? 'active' : '' }}">
                                    <a href="{{ url('chatbot') }}" class="menu-link">
                                        <i class="menu-icon icon-base ri ri-robot-2-line"></i>
                                        <div>AI Assistant</div>
                                    </a>
                                </li> --}} 

                                <!-- Master -->
                                @if($user && ($isSuper || $user->can('view states') || $user->can('view cities') || $user->can('view service-points') || $user->can('view uoms') || $user->can('view leave-types') || $user->can('view colors') || $user->can('view operation-stages') || $user->can('view zones') || $user->can('view size-ratio') || $user->can('view fabric-type') || $user->can('view fabric-sizes') || $user->can('view charges') || $user->can('view store-location') || $user->can('view departments') || $user->can('view taxes') || $user->can('view styles') || $user->can('view stores') || $user->can('view shipping-methods') || $user->can('view transport-mode') || $user->can('view drivers') || $user->can('view fits') || $user->can('view patti-types') || $user->can('view collar-types') || $user->can('view cuff-types') || $user->can('view pocket-types') || $user->can('view bottom-cuts') || $user->can('view shifts') || $user->can('view production-services') || $user->can('view warehouses') ||  $user->can('view customers') || $user->can('view suppliers') || $user->can('view service-providers') || $user->can('view sales-agents') || $user->can('view purchase-commission-agent') || $user->can('view store-categories') || $user->can('view raw-materials') || $user->can('view brand-categories') || $user->can('view brands') || $user->can('view items') || $user->can('view process-groups') || $user->can('view seasons') || $user->can('view retailers') || $user->can('view devices')))
                                    <li
                                        class="menu-item master-dropdown {{ (request()->is('states*') || request()->is('cities*') || request()->is('places*') || request()->is('uoms*') || request()->is('leave_types*') || request()->is('leave-types*') || request()->is('colors*') || request()->is('operation_stages*') || request()->is('zones*') || request()->is('size_ratio*') || request()->is('fabric_type*') || request()->is('fabric-sizes*') || request()->is('charges*') || request()->is('store_location*') || request()->is('departments*') || request()->is('taxes*') || request()->is('stores*') || request()->is('styles*') || request()->is('fits*') || request()->is('patti_types*') || request()->is('collar_types*') || request()->is('cuff_types*') || request()->is('pocket_types*') || request()->is('bottom_cuts*') || request()->is('shifts*') || request()->is('production_services*') || request()->is('warehouses*') || request()->is('customers*') || request()->is('suppliers*') || request()->is('service_providers*') || request()->is('sales_agents*') || request()->is('purchase_commission_agent*') || request()->is('store_categories*') || request()->is('raw_materials*') || request()->is('brand_categories*') || request()->is('brands*') || request()->is('items*') || request()->is('item_prices*') || request()->is('fg-min-stocks*') || request()->is('standard_consumptions*') || request()->is('process_groups*') || request()->is('seasons*') || request()->is('swatch_seasons*') || request()->is('shipping_methods*') || request()->is('transport_modes*') || request()->is('drivers*') || request()->is('retailers*') || (request()->is('devices*'))) ? 'active' : '' }}">
                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-layout-2-line"></i>
                                            <div>Master</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view states'))
                                                <li class="menu-item {{ request()->is('states*') ? 'active' : '' }}">
                                                    <a href="{{ url('states') }}" class="menu-link">
                                                        <div>States</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view cities'))
                                                <li class="menu-item {{ request()->is('cities*') ? 'active' : '' }}">
                                                    <a href="{{ url('cities') }}" class="menu-link">
                                                        <div>Cities</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view service-points'))
                                                <li class="menu-item {{ request()->is('places*') ? 'active' : '' }}">
                                                    <a href="{{ url('places') }}" class="menu-link">
                                                        <div>Places (Service Points)</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view uoms'))
                                                <li class="menu-item {{ request()->is('uoms*') ? 'active' : '' }}">
                                                    <a href="{{ url('uoms') }}" class="menu-link">
                                                        <div>UOM</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view leave-types'))
                                                <li class="menu-item {{ (request()->is('leave_types*') || request()->is('leave-types*')) ? 'active' : '' }}">
                                                    <a href="{{ url('leave_types') }}" class="menu-link">
                                                        <div>Leave Types</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view colors'))
                                                <li class="menu-item {{ request()->is('colors*') ? 'active' : '' }}">
                                                    <a href="{{ url('colors') }}" class="menu-link">
                                                        <div>Colors</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view operation-stages'))
                                                <li class="menu-item {{ request()->is('operation_stages*') ? 'active' : '' }}">
                                                    <a href="{{ url('operation_stages') }}" class="menu-link">
                                                        <div>Operation Stages</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view zones'))
                                                <li class="menu-item {{ request()->is('zones*') ? 'active' : '' }}">
                                                    <a href="{{ url('zones') }}" class="menu-link">
                                                        <div>Zones</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view size-ratio'))
                                                <li class="menu-item {{ request()->is('size_ratio*') ? 'active' : '' }}">
                                                    <a href="{{ url('size_ratio') }}" class="menu-link">
                                                        <div>Size & Ratio</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view fabric-type'))
                                                <li class="menu-item {{ request()->is('fabric_type*') ? 'active' : '' }}">
                                                    <a href="{{ url('fabric_type') }}" class="menu-link">
                                                        <div>Fabric Type</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view fabric-sizes'))
                                                <li class="menu-item {{ request()->is('fabric-sizes*') ? 'active' : '' }}">
                                                    <a href="{{ url('fabric-sizes') }}" class="menu-link">
                                                        <div>Fabric Size (Width)</div>
                                                    </a>
                                                </li>
                                            @endif

                                            <li class="menu-item {{ request()->is('core-material-settings*') ? 'active' : '' }}">
                                                <a href="{{ url('core-material-settings') }}" class="menu-link">
                                                    <div>Core Material Planning Master</div>
                                                </a>
                                            </li>

                                            @if($isSuper || $user->can('view charges'))
                                                <li class="menu-item {{ request()->is('charges*') ? 'active' : '' }}">
                                                    <a href="{{ url('charges') }}" class="menu-link">
                                                        <div>Charges</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view departments'))
                                                <li class="menu-item {{ request()->is('departments*') ? 'active' : '' }}">
                                                    <a href="{{ url('departments') }}" class="menu-link">
                                                        <div>Departments</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view taxes'))
                                                <li class="menu-item {{ request()->is('taxes*') ? 'active' : '' }}">
                                                    <a href="{{ url('taxes') }}" class="menu-link">
                                                        <div>Taxes</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view styles'))
                                                <li class="menu-item {{ request()->is('styles*') ? 'active' : '' }}">
                                                    <a href="{{ url('styles') }}" class="menu-link">
                                                        <div>Styles</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view stores'))
                                                <li class="menu-item {{ request()->is('stores*') ? 'active' : '' }}">
                                                    <a href="{{ url('stores') }}" class="menu-link">
                                                        <div>Stores</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view devices'))
                                                <li class="menu-item {{ request()->is('devices*') ? 'active' : '' }}">
                                                    <a href="{{ url('devices') }}" class="menu-link">
                                                        <div>Devices</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view shipping-methods') || $user->can('view transport-mode') || $user->can('view drivers'))
                                                <li
                                                    class="menu-item {{ (request()->is('shipping_methods*') || request()->is('transport_modes*') || request()->is('drivers*')) ? 'active' : '' }}">
                                                    <a href="javascript:void(0)" class="menu-link menu-toggle">
                                                        <div>Logistics Master</div>
                                                    </a>
                                                    <ul class="menu-sub">
                                                        @if($isSuper || $user->can('view shipping-methods'))
                                                            <li
                                                                class="menu-item {{ request()->is('shipping_methods*') ? 'active' : '' }}">
                                                                <a href="{{ url('shipping_methods') }}" class="menu-link">
                                                                    <div>Shipping Methods</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view transport-mode'))
                                                            <li
                                                                class="menu-item {{ request()->is('transport_modes*') ? 'active' : '' }}">
                                                                <a href="{{ url('transport_modes') }}" class="menu-link">
                                                                    <div>Transport Mode</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view drivers'))
                                                            <li
                                                                class="menu-item {{ request()->is('drivers*') ? 'active' : '' }}">
                                                                <a href="{{ url('drivers') }}" class="menu-link">
                                                                    <div>Drivers</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                    </ul>
                                                </li>
                                            @endif

                                            <!-- Tailoring Specification -->
                                            @if($isSuper || $user->can('view fits') || $user->can('view patti-types') || $user->can('view collar-types') || $user->can('view cuff-types') || $user->can('view pocket-types') || $user->can('view bottom-cuts') || $user->can('view process-groups') || $user->can('view seasons'))
                                                <li
                                                    class="menu-item {{ (request()->is('fits*') || request()->is('patti_types*') || request()->is('collar_types*') || request()->is('cuff_types*') || request()->is('pocket_types*') || request()->is('bottom_cuts*') || request()->is('process_groups*') || request()->is('seasons*') || request()->is('swatch_seasons*')) ? 'active' : '' }}">
                                                    <a href="javascript:void(0)" class="menu-link menu-toggle">
                                                        <div>Tailoring Specification</div>
                                                    </a>
                                                    <ul class="menu-sub">
                                                        @if($isSuper || $user->can('view fits'))
                                                            <li class="menu-item {{ request()->is('fits*') ? 'active' : '' }}">
                                                                <a href="{{ url('fits') }}" class="menu-link">
                                                                    <div>Fits</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view patti-types'))
                                                            <li
                                                                class="menu-item {{ request()->is('patti_types*') ? 'active' : '' }}">
                                                                <a href="{{ url('patti_types') }}" class="menu-link">
                                                                    <div>Patti Types</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view collar-types'))
                                                            <li
                                                                class="menu-item {{ request()->is('collar_types*') ? 'active' : '' }}">
                                                                <a href="{{ url('collar_types') }}" class="menu-link">
                                                                    <div>Collar Types</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view cuff-types'))
                                                            <li
                                                                class="menu-item {{ request()->is('cuff_types*') ? 'active' : '' }}">
                                                                <a href="{{ url('cuff_types') }}" class="menu-link">
                                                                    <div>Cuff Types</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view pocket-types'))
                                                            <li
                                                                class="menu-item {{ request()->is('pocket_types*') ? 'active' : '' }}">
                                                                <a href="{{ url('pocket_types') }}" class="menu-link">
                                                                    <div>Pocket Types</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view bottom-cuts'))
                                                            <li
                                                                class="menu-item {{ request()->is('bottom_cuts*') ? 'active' : '' }}">
                                                                <a href="{{ url('bottom_cuts') }}" class="menu-link">
                                                                    <div>Bottom Cuts</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view process-groups'))
                                                            <li
                                                                class="menu-item {{ request()->is('process_groups*') ? 'active' : '' }}">
                                                                <a href="{{ url('process_groups') }}" class="menu-link">
                                                                    <div>Process Group</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view seasons'))
                                                            <li class="menu-item {{ request()->is('seasons*') ? 'active' : '' }}">
                                                                <a href="{{ url('seasons') }}" class="menu-link">
                                                                    <div>Seasons</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view swatch-seasons') || $user->can('view seasons') || $user->can('view swatches'))
                                                            <li class="menu-item {{ request()->is('swatch_seasons*') ? 'active' : '' }}">
                                                                <a href="{{ url('swatch_seasons') }}" class="menu-link">
                                                                    <div>Swatch Seasons</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                    </ul>
                                                </li>
                                            @endif
                                            @if($isSuper || $user->can('view shifts') || $user->can('view production-services'))
                                                <li

                                                    class="menu-item {{ (request()->is('shifts*') || request()->is('production_services*')) ? 'active' : '' }}">
                                                    <a href="javascript:void(0)" class="menu-link menu-toggle">
                                                        <div>Production Master</div>
                                                    </a>
                                                    <ul class="menu-sub">
                                                        {{-- @if($isSuper || $user->can('view shifts'))
                                                            <li class="menu-item {{ request()->is('shifts*') ? 'active' : '' }}">
                                                                <a href="{{ url('shifts') }}" class="menu-link">
                                                                    <div>Shifts</div>
                                                                </a>
                                                            </li>
                                                        @endif --}}
                                                        @if($isSuper || $user->can('view production-services'))
                                                            <li
                                                                class="menu-item {{ request()->is('production_services*') ? 'active' : '' }}">
                                                                <a href="{{ url('production_services') }}" class="menu-link">
                                                                    <div>Services</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                    </ul>
                                                </li>
                                            @endif

                                            <!-- Warehouse Master -->
                                            @if($isSuper || $user->can('view warehouses') || $user->can('view store-location'))
                                                <li
                                                    class="menu-item {{ (request()->is('warehouses*') || request()->is('store_location*')) ? 'active' : '' }}">
                                                    <a href="javascript:void(0)" class="menu-link menu-toggle">
                                                        <div>Warehouse Master</div>
                                                    </a>
                                                    <ul class="menu-sub">
                                                        @if($isSuper || $user->can('view warehouses') || $user->can('view store-location'))
                                                            <li
                                                                class="menu-item {{ request()->is('warehouses*') ? 'active' : '' }}">
                                                                <a href="{{ url('warehouses') }}" class="menu-link">
                                                                    <div>Warehouse</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view store-location'))
                                                            <li
                                                                class="menu-item {{ request()->is('store_location*') ? 'active' : '' }}">
                                                                <a href="{{ url('store_location') }}" class="menu-link">
                                                                    <div>Store Location</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                    </ul>
                                                </li>
                                            @endif

                                            <!-- Parties -->
                                            @if($isSuper || $user->can('view customers') || $user->can('view suppliers') || $user->can('view service-providers') || $user->can('view sales-agents') || $user->can('view purchase-commission-agent') || $user->can('view retailers'))

                                                <li
                                                    class="menu-item {{ (request()->is('customers*') || request()->is('suppliers*') || request()->is('service_providers*') || request()->is('sales_agents*') || request()->is('purchase_commission_agent*') || request()->is('retailers*')) ? 'active' : '' }}">
                                                    <a href="javascript:void(0)" class="menu-link menu-toggle">
                                                        <div>Parties</div>
                                                    </a>
                                                    <ul class="menu-sub">
                                                        {{-- Retailers menu hidden --}}
                                                        {{-- @if($isSuper || $user->can('view retailers'))
                                                            <li class="menu-item {{ request()->is('retailers*') ? 'active' : '' }}">
                                                                <a href="{{ url('retailers') }}" class="menu-link">
                                                                    <div>Retailers</div>
                                                                </a>
                                                            </li>
                                                        @endif --}}
                                                        @if($isSuper || $user->can('view customers'))
                                                            <li class="menu-item {{ request()->is('customers*') ? 'active' : '' }}">
                                                                <a href="{{ url('customers') }}" class="menu-link">
                                                                    <div>Customers</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view purchase-commission-agent'))
                                                            <li class="menu-item {{ request()->is('purchase_commission_agent*') ? 'active' : '' }}">
                                                                <a href="{{ url('purchase_commission_agent') }}" class="menu-link">
                                                                    <div>Purchase Commission Agent</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view suppliers'))
                                                            <li class="menu-item {{ request()->is('suppliers*') ? 'active' : '' }}">
                                                                <a href="{{ url('suppliers') }}" class="menu-link">
                                                                    <div>Suppliers</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view service-providers'))
                                                            <li
                                                                class="menu-item {{ request()->is('service_providers*') ? 'active' : '' }}">
                                                                <a href="{{ url('service_providers') }}" class="menu-link">
                                                                    <div>Service Providers</div>
                                                                </a>
                                                            </li>
                                                        @endif

                                                        @if($isSuper || $user->can('view sales-agents'))
                                                            <li
                                                                class="menu-item {{ request()->is('sales_agents*') ? 'active' : '' }}">
                                                                <a href="{{ url('sales_agents') }}" class="menu-link">
                                                                    <div>Sales Agents</div>
                                                                </a>
                                                            </li>
                                                        @endif


                                                    </ul>
                                                </li>
                                            @endif

                                            <!-- Item Setup -->
                                            @if($isSuper || $user->can('view store-categories') || $user->can('view raw-materials') || $user->can('view standard-consumption') || $user->can('view brand-categories') || $user->can('view brands') || $user->can('view items'))

                                                <li
                                                    class="menu-item {{ (request()->is('store_categories*') || request()->is('raw_materials*') || request()->is('standard_consumptions*') || request()->is('brand_categories*') || request()->is('brands*') || request()->is('items*') || request()->is('item_prices*') || request()->is('fg-min-stocks*')) ? 'active' : '' }}">
                                                    <a href="javascript:void(0)" class="menu-link menu-toggle">
                                                        <div>Item Setup</div>
                                                    </a>
                                                    <ul class="menu-sub menu-restricted-scroll">
                                                        @if($isSuper || $user->can('view store-categories'))
                                                            <li
                                                                class="menu-item {{ request()->is('store_categories*') ? 'active' : '' }}">
                                                                <a href="{{ url('store_categories') }}" class="menu-link">
                                                                    <div>Store Category</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view raw-materials'))
                                                            <li
                                                                class="menu-item {{ request()->is('raw_materials*') ? 'active' : '' }}">
                                                                <a href="{{ url('raw_materials') }}" class="menu-link">
                                                                    <div>Raw Materials</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view brand-categories'))
                                                            <li
                                                                class="menu-item {{ request()->is('brand_categories*') ? 'active' : '' }}">
                                                                <a href="{{ url('brand_categories') }}" class="menu-link">
                                                                    <div>Brand Category</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view brands'))
                                                            <li class="menu-item {{ request()->is('brands*') ? 'active' : '' }}">
                                                                <a href="{{ url('brands') }}" class="menu-link">
                                                                    <div>Brands</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view items'))
                                                            <li class="menu-item {{ request()->is('items*') ? 'active' : '' }}">
                                                                <a href="{{ url('items') }}" class="menu-link">
                                                                    <div>Items</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view item-prices'))
                                                            <li class="menu-item {{ request()->is('item_prices*') ? 'active' : '' }}">
                                                                <a href="{{ url('item_prices') }}" class="menu-link">
                                                                    <div>Item Prices</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view fg-min-stocks'))
                                                            <li class="menu-item {{ request()->is('fg-min-stocks*') ? 'active' : '' }}">
                                                                <a href="{{ url('fg-min-stocks') }}" class="menu-link">
                                                                    <div>FG Minimum Stocks</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                        @if($isSuper || $user->can('view standard-consumption'))
                                                            <li
                                                                class="menu-item {{ request()->is('standard_consumptions*') ? 'active' : '' }}">
                                                                <a href="{{ url('standard_consumptions') }}" class="menu-link">
                                                                    <div>Standard Consumption</div>
                                                                </a>
                                                            </li>
                                                        @endif
                                                    </ul>
                                                </li>
                                            @endif
                                        </ul>
                                    </li>
                                @endif
                                
                                <!-- Employees -->
                                @if($user && ($isSuper || $user->can('view roles') || $user->can('view employees')))
                                    <li
                                        class="menu-item {{ request()->is('employees*') || request()->is('roles*') ? 'active' : '' }}">
                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-user-add-line"></i>
                                            <div class="itm">Employees</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view roles'))
                                                <li class="menu-item {{ request()->is('roles*') ? 'active' : '' }}">
                                                    <a href="{{ url('roles') }}" class="menu-link">
                                                        <div>Roles</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view employees'))
                                                <li class="menu-item {{ request()->is('employees*') ? 'active' : '' }}">
                                                    <a href="{{ url('employees') }}" class="menu-link">
                                                        <div>Employees</div>
                                                    </a>
                                                </li>
                                            @endif
                                        </ul>
                                    </li>
                                @endif

                                <!-- Purchase -->
                                @if($user && ($isSuper || $user->can('view purchase-order') || $user->can('view purchase-invoice')))
                                    <li
                                        class="menu-item {{ (request()->is('purchase_orders*') || request()->is('purchase_invoices*')) ? 'active' : '' }}">
                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-file-list-3-line"></i>
                                            <div>Purchase</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view purchase-order'))
                                                <li class="menu-item {{ request()->is('purchase_orders*') ? 'active' : '' }}">
                                                    <a href="{{ url('purchase_orders') }}" class="menu-link">
                                                        <div>Purchase Orders</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view purchase-invoice'))
                                                <li class="menu-item {{ request()->is('purchase_invoices*') ? 'active' : '' }}">
                                                    <a href="{{ url('purchase_invoices') }}" class="menu-link">
                                                        <div>Purchase Invoices</div>
                                                    </a>
                                                </li>
                                            @endif

                                        </ul>
                                    </li>
                                @endif

                                <!-- Store -->
                                @if($user && ($isSuper || $user->can('view grn-entry') || $user->can('view stock-entry-raw-materials') || $user->can('view stock-entry-finished-goods') || $user->can('view debit-notes') || $user->can('view stock-consumable-return')))
                                    <li
                                        class="menu-item {{ (request()->is('grn_entries*') || request()->is('stock_entries*') || request()->is('stock_movements*') || request()->is('fg_stock_taking*') || request()->is('debit_notes*') || request()->is('stock_consumables_returns*')  || request()->is('swatches*')) ? 'active' : '' }}">
                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-shopping-bag-line"></i>
                                            <div>Store</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view grn-entry'))
                                                <li class="menu-item {{ request()->is('grn_entries*') ? 'active' : '' }}">
                                                    <a href="{{ url('grn_entries') }}" class="menu-link">
                                                        <div>GRN Entry</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view stock-entry-raw-materials') || $user->can('view stock-entry-finished-goods'))
                                                <li class="menu-item {{ request()->is('stock_entries*') ? 'active' : '' }}">
                                                    <a href="{{ url('stock_entries') }}" class="menu-link">
                                                        <div>Stock Entry</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view stock-entry-finished-goods') || $user->can('create stock-entry-finished-goods'))
                                                <li class="menu-item {{ request()->is('stock_movements') || request()->is('stock_movements/[0-9]*') ? 'active' : '' }}">
                                                    <a href="{{ url('stock_movements') }}" class="menu-link">
                                                        <div>Stock Movement</div>
                                                    </a>
                                                </li>
                                                {{-- Hidden for now: Stock Location Audit
                                                <li class="menu-item {{ request()->is('stock_movements/location-audit*') ? 'active' : '' }}">
                                                    <a href="{{ url('stock_movements/location-audit') }}" class="menu-link">
                                                        <div>Stock Location Audit</div>
                                                    </a>
                                                </li>
                                                --}}
                                            @endif


                                            @if($isSuper || $user->can('view debit-notes'))
                                                <li class="menu-item {{ request()->is('debit_notes*') ? 'active' : '' }}">
                                                    <a href="{{ url('debit_notes') }}" class="menu-link">
                                                        <div>Debit Notes</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view stock-consumable-return'))
                                                <li
                                                    class="menu-item {{ request()->is('stock_consumables_returns*') ? 'active' : '' }}">
                                                    <a href="{{ url('stock_consumables_returns') }}" class="menu-link">
                                                        <div>Stock Consumables & Returns Management</div>
                                                    </a>
                                                </li>
                                            @endif
                                            
                                            {{-- <li class="menu-item {{ request()->is('swatches*') ? 'active' : '' }}">
                                                <a href="{{ url('swatches') }}" class="menu-link">
                                                    <div>Swatch Management</div>
                                                </a>
                                            </li> --}}
                                        </ul>
                                    </li>
                                @endif

                                {{-- Production --}}
                                @if($user && ($isSuper || $user->can('view production') || $user->can('view job-card') || $user->can('view task-management') || $user->can('view production-receipts')))
                                    <li
                                        class="menu-item {{ (request()->is('job_card_entries*') || request()->is('production_receipts*') || request()->is('task_management*')) ? 'active' : '' }}">
                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-inbox-line"></i>
                                            <div>Production</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view job-card'))
                                                <li class="menu-item {{ request()->is('job_card_entries*') ? 'active' : '' }}">
                                                    <a href="{{ url('job_card_entries') }}" class="menu-link">
                                                        <div>Job Card Entry</div>
                                                    </a>
                                                </li>
                                            @endif
                                            @if($isSuper || $user->can('view task-management'))
                                                <li class="menu-item {{ request()->is('task_management*') ? 'active' : '' }}">
                                                    <a href="{{ url('task_management') }}" class="menu-link">
                                                        <div>Task Management</div>
                                                    </a>
                                                </li>
                                            @endif
                                            @if($isSuper || $user->can('view production-receipts'))
                                                <li
                                                    class="menu-item {{ request()->is('production_receipts*') ? 'active' : '' }}">
                                                    <a href="{{ url('production_receipts') }}" class="menu-link">
                                                        <div>Production Receipts</div>
                                                    </a>
                                                </li>
                                            @endif
                                        </ul>
                                    </li>
                                @endif
                                @if($isSuper || $user->can('view sales-order') || $user->can('view sales-invoice') || $user->can('view transport-handover') || $user->can('view credit-notes'))
                                    <li
                                        class="menu-item {{ (request()->is('sales_orders*') || request()->is('sales_invoices*') || request()->is('transport_bookings*') || request()->is('credit_notes*')) ? 'active' : '' }}">
                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-order-play-line"></i>
                                            <div>Sales</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view sales-order'))
                                                <li class="menu-item {{ request()->is('sales_orders*') ? 'active' : '' }}">
                                                    <a href="{{ url('sales_orders') }}" class="menu-link">
                                                        <div>Sales Orders</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view sales-invoice'))
                                                <li class="menu-item {{ request()->is('sales_invoices*') ? 'active' : '' }}">
                                                    <a href="{{ url('sales_invoices') }}" class="menu-link">
                                                        <div>Sales Invoices</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view transport-handover'))
                                                <li class="menu-item {{ request()->is('transport_bookings*') ? 'active' : '' }}">
                                                    <a href="{{ url('transport_bookings') }}" class="menu-link">
                                                        <div>Transport Handover / LR Register</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view credit-notes'))
                                                <li class="menu-item {{ request()->is('credit_notes*') ? 'active' : '' }}">
                                                    <a href="{{ url('credit_notes') }}" class="menu-link">
                                                        <div>Credit Notes</div>
                                                    </a>
                                                </li>
                                            @endif
                                        </ul>
                                    </li>
                                @endif
                                @if($isSuper || $user->can('view billing'))
                                    <li class="menu-item {{ request()->is('billing*') ? 'active' : '' }}">
                                        <a href="{{ url('billing') }}" class="menu-link">
                                            <i class="menu-icon icon-base ri ri-file-list-3-line"></i>
                                            <div>Billing</div>
                                        </a>
                                    </li>
                                @endif
                                @if($isSuper || $user->can('view manage-payments'))
                                    <li class="menu-item {{ request()->is('payments*') ? 'active' : '' }}">
                                        <a href="{{ url('payments') }}" class="menu-link">
                                            <i class="menu-icon icon-base ri ri-bank-card-line"></i>
                                            <div>Manage Payments</div>
                                        </a>
                                    </li>
                                @endif

                                @php
                                    $isEmployeeUser = $user && isset($user->emp_id) && !empty($user->emp_id) && !$isSuper;
                                @endphp
                                @if($user && ($isSuper || $user->can('view attendance') || $user->can('view manage-leaves') || $user->can('view overtime') || $user->can('view monthly-payroll') || $isEmployeeUser))
                                    <li
                                        class="menu-item {{ ((request()->is('attendances*') || request()->is('view_attendance/*') || request()->is('leave') || request()->is('leaves*') || request()->is('add_leave*') || request()->is('view_leave/*') || request()->is('view_details/*') || request()->is('overtime*') || request()->is('view_overtime/*') || request()->is('monthly_payroll*') || request()->is('add_monthly_payroll*') || request()->is('payslip*') || request()->is('employee_attendance*')) && !request()->is('leave_types*') && !request()->is('leave-types*')) ? 'active' : '' }}">

                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-money-rupee-circle-line"></i>
                                            <div>Emp. Payroll & Attendance</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view attendance'))
                                                <li class="menu-item {{ request()->is('attendances*') || request()->is('view_attendance/*') ? 'active' : '' }}">
                                                    <a href="{{ url('attendances') }}" class="menu-link">
                                                        <div>Attendances</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isEmployeeUser || $user->can('my-attendance-report'))
                                                <li class="menu-item {{ request()->is('employee_attendance*') ? 'active' : '' }}">
                                                    <a href="{{ url('employee_attendance') }}" class="menu-link">
                                                        <div>Employee Attendance</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view manage-leaves'))
                                                <li class="menu-item {{ ((request()->is('leave') || request()->is('leaves*') || request()->is('add_leave*') || request()->is('view_leave/*') || request()->is('view_details/*')) && !request()->is('leave_types*') && !request()->is('leave-types*')) ? 'active' : '' }}">
                                                    <a href="{{ url('leaves') }}" class="menu-link">
                                                        <div>Manage Leaves</div>
                                                    </a>
                                                </li>
                                            @endif
                                            @if($isSuper || $user->can('view overtime'))
                                                <li class="menu-item {{ request()->is('overtime*') || request()->is('view_overtime/*') ? 'active' : '' }}">
                                                    <a href="{{ url('overtime') }}" class="menu-link">
                                                        <div>Overtime</div>
                                                    </a>
                                                </li>
                                            @endif
                                            @if($isSuper || $user->can('view monthly-payroll'))
                                                <li class="menu-item
                                                    {{ request()->is('monthly_payroll*') ||
                                                    request()->is('add_monthly_payroll*') ||
                                                    request()->is('view_monthly_payroll*')
                                                    ? 'active' : '' }}">
                                                    <a href="{{ url('monthly_payroll') }}"
                                                    class="menu-link">
                                                        <div>Monthly Payroll</div>
                                                    </a>
                                                </li>
                                            @endif
                                            {{-- @if($isSuper || $user->can('view payslip-generation'))
                                                <li class="menu-item {{ request()->is('payslip*') ? 'active' : '' }}">
                                                    <a href="{{ url('payslip') }}" class="menu-link">
                                                        <div>Payslip Generation</div>
                                                    </a>
                                                </li>
                                            @endif --}}
                                        </ul>
                                    </li>
                                @endif
                                <!-- System Utility -->
                                @if($user && ($isSuper || $user->can('view document-repository') || $user->can('view log') || $user->can('view backup-restore')))
                                    <li class="menu-item {{ request()->is('document_repository*') || request()->is('logs') || request()->is('backup_restore') ? 'active' : '' }}">
                                        <a href="javascript:void(0)" class="menu-link menu-toggle">
                                            <i class="menu-icon icon-base ri ri-database-2-line"></i>
                                            <div>System Utility</div>
                                        </a>
                                        <ul class="menu-sub">
                                            @if($isSuper || $user->can('view document-repository'))
                                                <li class="menu-item {{ request()->is('document_repository*') ? 'active' : '' }}">
                                                    <a href="{{ url('document_repository') }}" class="menu-link">
                                                        <div>Document Repository</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view log'))
                                                <li class="menu-item {{ request()->is('logs') ? 'active' : '' }}">
                                                    <a href="{{ url('logs') }}" class="menu-link">
                                                        <div>Logs & Audit Log</div>
                                                    </a>
                                                </li>
                                            @endif

                                            @if($isSuper || $user->can('view backup-restore'))
                                                <li class="menu-item {{ request()->is('backup_restore') ? 'active' : '' }}">
                                                    <a href="{{ url('backup_restore') }}" class="menu-link">
                                                        <div>Backup & Restore</div>
                                                    </a>
                                                </li>
                                            @endif
                                        </ul>
                                    </li>
                                @endif
                                <!-- Reports -->
                                @if($user && ($isSuper || $user->can('view sales-marketing-report') || $user->can('view warehouse-report') || $user->can('view production-report') || $user->can('view payroll-reports')))
                                <li class="menu-item {{  request()->is('sales_marketing_reports*') || request()->is('warehouse_reports*') || request()->is('production_reports*') || request()->is('purchase_reports*') || request()->is('payroll_reports*')? 'active' : '' }}">
                                    <a href="javascript:void(0)" class="menu-link menu-toggle">
                                        <i class="menu-icon icon-base ri ri-file-chart-line"></i>
                                        <div>Reports</div>
                                    </a>

                                    <ul class="menu-sub">
                                        @if($isSuper || $user->can('view sales-marketing-report'))
                                        <li
                                            class="menu-item {{ request()->is('sales_marketing_reports*') ? 'active' : '' }}">
                                            <a href="{{ url('sales_marketing_reports') }}" class="menu-link">
                                                <div>Sales & Marketing Reports</div>
                                            </a>
                                        </li>
                                        @endif
                                        @if($isSuper || $user->can('view warehouse-report'))
                                        <li class="menu-item {{ request()->is('warehouse_reports*') ? 'active' : '' }}">
                                            <a href="{{ url('warehouse_reports') }}" class="menu-link">
                                                <div>Warehouse Reports</div>
                                            </a>
                                        </li>
                                        @endif
                                        @if($isSuper || $user->can('view production-report'))
                                        <li class="menu-item {{ request()->is('production_reports*') ? 'active' : '' }}">
                                            <a href="{{ url('production_reports') }}" class="menu-link">
                                                <div>Production Reports</div>
                                            </a>
                                        </li>
                                        @endif
                                        @if($isSuper || $user->can('view purchase-report'))
                                        <li class="menu-item {{ request()->is('purchase_reports*') ? 'active' : '' }}">
                                            <a href="javascript:void(0)" class="menu-link menu-toggle">
                                                <div>Purchase Reports</div>
                                            </a>
                                            <ul class="menu-sub">
                                                <li class="menu-item {{ request()->is('purchase_reports/fabric*') ? 'active' : '' }}">
                                                    <a href="{{ url('purchase_reports/fabric') }}" class="menu-link">
                                                        <div>Fabric Store</div>
                                                    </a>
                                                </li>
                                                <li class="menu-item {{ request()->is('purchase_reports/accessories*') ? 'active' : '' }}">
                                                    <a href="{{ url('purchase_reports/accessories') }}" class="menu-link">
                                                        <div>Accessories Store</div>
                                                    </a>
                                                </li>
                                                <li class="menu-item {{ request()->is('purchase_reports/dhoties*') ? 'active' : '' }}">
                                                    <a href="{{ url('purchase_reports/dhoties') }}" class="menu-link">
                                                        <div>Dhoties Store</div>
                                                    </a>
                                                </li>
                                            </ul>
                                        </li>
                                        @endif
                                        @if($isSuper || $user->can('view payroll-reports'))
                                            <li class="menu-item {{ request()->is('payroll_reports*') ? 'active' : '' }}">
                                                <a href="{{ url('payroll_reports') }}" class="menu-link">
                                                    <div>Payroll Reports</div>
                                                </a>
                                            </li>
                                        @endif
                                    </ul>
                                </li>
                            @endif
                            @if($user && ($isSuper || $user->can('view ticket-management')))
                                    <!-- Ticket Management -->
                                    <li class="menu-item {{ request()->is('ticket_management*') ? 'active' : '' }}">
                                        <a href="{{ url('ticket_management') }}" class="menu-link">
                                            <i class="menu-icon icon-base ri ri-customer-service-2-line"></i>
                                            <div>Ticket Management</div>
                                        </a>
                                    </li>
                                @endif
                                <!-- Settings -->
                                @if($user && ($isSuper || $user->can('view settings')))
                                    <li class="menu-item {{ request()->is('settings') ? 'active' : '' }}">
                                        <a href="{{ url('settings') }}" class="menu-link">
                                            <i class="menu-icon icon-base ri ri-settings-5-line"></i>
                                            <div>Settings</div>
                                        </a>
                                    </li>
                                @endif
                                <!-- TaxPro Credentials -->
                                @php
                                    $canAccessTaxPro = $user && (
                                        $isSuper 
                                        || $user->can('view settings')
                                        || $user->hasRole(['Admin', 'Super Admin', 'ADMIN', 'SUPER ADMIN', 'MANAGING DIRECTOR', 'IT INCHARGE', 'ACCOUNTANT', 'Accountant', 'accountant'])
                                        || ($user->role && in_array(strtoupper($user->role->name), ['ADMIN', 'SUPER ADMIN', 'MANAGING DIRECTOR', 'IT INCHARGE', 'ACCOUNTANT']))
                                    );
                                @endphp
                                @if($canAccessTaxPro)
                                    <li class="menu-item {{ request()->is('taxpro-credentials*') ? 'active' : '' }}">
                                        <a href="{{ url('taxpro-credentials') }}" class="menu-link">
                                            <i class="menu-icon icon-base ri ri-shield-keyhole-line"></i>
                                            <div>TaxPro Credentials</div>
                                        </a>
                                    </li>
                                @endif
                                <!-- Spacer to prevent last item from being hidden by the next arrow -->
                                <li class="menu-item d-none d-lg-block" style="width: 50px; pointer-events: none; visibility: hidden;"></li>
                            </ul>
                        </div>
                        <a href="#" class="menu-horizontal-next"></a>
                    </div>
                </aside>
