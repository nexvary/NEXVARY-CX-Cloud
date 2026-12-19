# NEXVARY CX Cloud icon design system

The dashboard module cards and primary web navigation use a selected set of 16 original Microsoft Fluent UI System Icons — Color SVGs. The registry in `resources/js/components/icons/ProductIcon.tsx` records each name, category, bundled asset and localization key alongside shared source metadata. Vite bundles only the selected icons. The source artboard is 24 × 24 px. The React component renders it at 16, 20 or 24 CSS px in both Day and Night themes.

- **Source and version** [Microsoft Fluent UI System Icons 1.1.347](https://github.com/microsoft/fluentui-system-icons/tree/6c2c9075cf8952ef48369b2475233b6e9761efed/assets).
- **License** MIT, Copyright (c) 2020 Microsoft Corporation. Preserve the [vendored notice](../../resources/js/components/icons/assets/LICENSE) in redistributions.
- **Accessibility** Use an empty alternative when a neighboring title or control label already names the feature. For a standalone informative icon, pass a localized label. For an icon-only button, give the button an accessible name. Show state using text as well as color.
- **Placement** Use 24 px for dashboard modules and 20 px in navigation. Secondary actions retain the existing Lucide symbols. Directional controls follow the text direction. Module artwork keeps its source palette in both themes.
- **Android** Preserve the upstream visual meaning and MIT notice when importing the selected assets into Android. Check vector or raster rendering against the web source before shipping.

## نظام الأيقونات

تستخدم بطاقات لوحة المعلومات والقائمة الرئيسية في الويب مجموعة مختارة من 16 أيقونة Microsoft Fluent UI System Icons — Color الأصلية، بالإصدار 1.1.347 وترخيص MIT. يحتوي سجل الأيقونات على الاسم والفئة ومسار الأصل ومفتاح الترجمة. المصدر بحجم 24 × 24 بكسل، والمقاسات المتاحة للعرض هي 16 و20 و24 بكسل في الوضعين النهاري والليلي.

- تُضمّن الأيقونات المختارة مع التطبيق وتُحفظ معها [إشعارات الترخيص](../../resources/js/components/icons/assets/LICENSE).
- عندما يتوفر نص بجوار الأيقونة، يُترك النص البديل فارغًا. للأيقونة المستقلة اسم عربي أو إنجليزي وفق لغة الواجهة. يجب أن تصف تسميات الأزرار وظيفتها وأن تبقى الحالة مقروءة بالنص.
- تعرض البطاقات الأيقونة بحجم 24 بكسل، وتستخدم القائمة 20 بكسل. تُعكس عناصر التحكم الاتجاهية حسب اتجاه القراءة، وتحتفظ أيقونات الوحدات بألوان المصدر.
- عند اعتماد هذه الأصول في Android، تُحفظ دلالتها البصرية وإشعار الترخيص ويُفحص عرضها في المظهرين.
