@extends('errors.layout')

@php($fieldAppRequired = isset($exception) && $exception->getMessage() === \App\Support\Crm\OfficeChannel::FIELD_APP_MESSAGE)
@section('code', '403')
@section('title', $fieldAppRequired ? 'Thao tác trên ứng dụng' : 'Truy cập bị từ chối')
@section('heading', $fieldAppRequired ? 'Thực hiện thao tác này trên ứng dụng Flutter.' : 'Bạn chưa có quyền truy cập trang này.')
@section('description', $fieldAppRequired ? 'CRM dành cho quản lý, tra cứu và phê duyệt tại văn phòng.' : 'Tài khoản của bạn chưa được cấp quyền truy cập nội dung này. Hãy quay về trang chủ để tiếp tục.')
@section('help', $fieldAppRequired ? 'Bạn có thể quay về CRM để xem chứng từ và báo cáo sau khi thao tác trên ứng dụng.' : 'Nếu cần sử dụng chức năng này, hãy liên hệ quản trị viên để được kiểm tra và cấp quyền.')
